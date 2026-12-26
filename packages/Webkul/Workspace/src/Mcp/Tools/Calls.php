<?php

namespace Webkul\Workspace\Mcp\Tools;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\S;
use Webkul\Workspace\Mcp\Tool;
use Webkul\Workspace\Mcp\Toolkit;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Platform\CallOutcomes;

/**
 * Calls placed or answered by an outside calling app (the BlackSync AI
 * calling app): pushed into the CRM with transcript, recording and AI
 * analysis, matched to a contact and optionally to a pipeline stage.
 */
class Calls extends Toolkit
{
    /** Prefix of request_key for calls pushed by an app, so retries update one row. */
    public const KEY = 'app:';

    public function tools(): array
    {
        return [
            Tool::make('record_call', 'Save a call made or answered by an AI calling app: transcript, recording, summary and outcome. Matches the contact by id, phone or email (creating them if new), can put them in a pipeline stage and schedule a follow-up. Sending the same external_id again updates that call.')
                ->group('Calls')->write()->args([
                    'external_id' => S::string('The calling app\'s own id for this call. Required; retries with it update the same call.', 150, 1),
                    'direction' => S::enum('outbound (default) or inbound.', ['outbound', 'inbound']),
                    'status' => S::string('Call status, e.g. completed, no-answer, busy, voicemail, failed.', 32),
                    'started_at' => S::datetime('When the call started (default now)'),
                    'duration_seconds' => S::integer('Length in seconds.', 0, 86400),
                    'from_number' => S::string('Calling number.', 64),
                    'to_number' => S::string('Called number.', 64),
                    'recording_url' => S::string('https URL of the recording.', 2000),
                    'transcript' => S::text('Full transcript.', 200000),
                    'summary' => S::text('Short summary.', 5000),
                    'outcome' => S::string('Outcome: one of '.implode(', ', array_keys(CallOutcomes::OUTCOMES)).' (plain words like "not interested" also work).', 255),
                    'next_steps' => S::strings('Next steps.', 20, 500),
                    'agent_name' => S::string('Name of the AI agent or campaign that made the call.', 120),
                    'contact' => S::object('Who was on the call. Matched by id, then phone, then email; created when not found.', [
                        'id' => S::id('Existing contact id.'),
                        'name' => S::string('Full name (used when creating).', 255),
                        'phone' => S::string('Phone.', 50),
                        'email' => S::email('Email.'),
                        'company' => S::string('Company name (used when creating).', 255),
                        'job_title' => S::string('Job title.', 255),
                    ]),
                    'pipeline' => S::object('Put the contact\'s opportunity in this pipeline stage, creating the opportunity if they have no open one there.', [
                        'pipeline_id' => S::id('Pipeline id (list_pipelines). Default: the default pipeline.'),
                        'stage_id' => S::id('Stage id.'),
                        'stage' => S::string('Stage name or code, instead of stage_id.', 100),
                        'opportunity_title' => S::string('Title when an opportunity is created.', 255),
                        'value' => S::number('Opportunity value.', 0),
                    ]),
                    'follow_up' => S::object('Create a follow-up task (only once per call).', [
                        'title' => S::string('Task title.', 255, 1),
                        'due_at' => S::string('Due date (YYYY-MM-DD) or ISO date-time.', 40),
                        'assignee_id' => S::id('Assign to this user. Default: you.'),
                    ], ['title']),
                ], ['external_id'])
                ->handle(fn (array $a, Context $c) => $this->record($a, $c)),

            Tool::make('list_calls', 'Calls in the CRM, newest first: by company, contact, phone number or date, optionally only those pushed by an app.')
                ->group('Calls')->read()->args([
                    'company_id' => S::id('Company id.'),
                    'contact_id' => S::id('Contact id (calls at their company to or from their phones).'),
                    'phone' => S::string('To or from this number.', 50),
                    'since' => S::datetime('Started at or after'),
                    'only_app' => S::boolean('Only calls pushed by a calling app.'),
                    'limit' => S::integer('Maximum calls (default 50).', 1, 200),
                ])
                ->handle(fn (array $a) => ['data' => $this->calls($a)->map(fn ($call) => $this->presentCall($call))->all()]),

            Tool::make('get_call', 'One call with transcript and analysis, by CRM call id or the app\'s external_id.')
                ->group('Calls')->read()->args(['call_id' => S::id('CRM call id.'), 'external_id' => S::string('The app\'s id for the call.', 150)])
                ->handle(fn (array $a) => $this->presentCall($this->find($a), true)),

            Tool::make('call_queue', 'Contacts to call next (Radar): people with a phone, with company status, open opportunity, last call and next follow-up. Filter by pipeline, stage, company status or days since the last call.')
                ->group('Calls')->read()->args([
                    'pipeline_id' => S::id('Only contacts with an open opportunity in this pipeline.'),
                    'stage_id' => S::id('Only contacts with an open opportunity in this stage.'),
                    'status' => S::string('Company status name.', 100),
                    'not_called_days' => S::integer('Skip contacts called in the last N days.', 1, 3650),
                    'query' => S::string('Name, company or phone contains.', 200),
                    'limit' => S::integer('Maximum contacts (default 50).', 1, 200),
                ])
                ->handle(fn (array $a) => ['data' => $this->queue($a)]),
        ];
    }

    protected function record(array $a, Context $c): array
    {
        $key = self::KEY.$a['external_id'];
        $call = Communication::query()->where('request_key', $key)->first();
        $data = $call?->data ?? [];
        abort_if($call && ! $this->visibleCompany($call->organization_id), 403, 'This call belongs to a record outside your access.');

        [$person, $created] = $call && ! empty($data['contact_id']) && ($found = $this->contacts()->find($data['contact_id']))
            ? [$found, false]
            : $this->person($a['contact'] ?? [], $a, $c);
        $companyId = $person->organization_id;

        $opportunity = null;
        if (! empty($a['pipeline'])) {
            $opportunity = $this->placeInPipeline($person, $a['pipeline'], $c);
        }

        $at = ! empty($a['started_at']) ? Carbon::parse($a['started_at'])->setTimezone(config('app.timezone')) : ($call?->created_at ?? now());
        $inbound = ($a['direction'] ?? ($call?->direction === 'inbound' ? 'inbound' : 'outbound')) === 'inbound';
        $analysis = array_filter([
            'summary' => $a['summary'] ?? ($data['analysis']['summary'] ?? null),
            'outcome' => $a['outcome'] ?? ($data['analysis']['outcome'] ?? null),
            'next_steps' => $a['next_steps'] ?? ($data['analysis']['next_steps'] ?? null),
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
        $recording = $a['recording_url'] ?? ($data['recording_url'] ?? null);
        abort_if($recording && ! (filter_var($recording, FILTER_VALIDATE_URL) && str_starts_with($recording, 'https://')), 422, 'recording_url must be an https URL.');

        $data = array_filter([
            'source' => 'blacksync_app',
            'external_id' => $a['external_id'],
            'via' => $c->clientName,
            'agent_name' => $a['agent_name'] ?? ($data['agent_name'] ?? null),
            'contact_id' => $person->id,
            'opportunity_id' => $opportunity['id'] ?? ($data['opportunity_id'] ?? null),
            'recording_url' => $recording,
            'duration_seconds' => $a['duration_seconds'] ?? ($data['duration_seconds'] ?? null),
            'analysis' => $analysis ?: null,
            'follow_up_task_id' => $data['follow_up_task_id'] ?? null,
            'outcome' => $data['outcome'] ?? null,
        ], fn ($v) => $v !== null);

        $values = [
            'organization_id' => $companyId,
            'user_id' => $call?->user_id ?? $c->user->id,
            'connection_id' => null,
            'kind' => 'call',
            'direction' => $inbound ? 'inbound' : 'outgoing',
            'status' => $a['status'] ?? ($call?->status ?? 'completed'),
            'remote_id' => mb_substr($key, 0, 255),
            'from_number' => $a['from_number'] ?? $call?->from_number,
            'to_number' => $a['to_number'] ?? $call?->to_number ?? $this->firstPhone($person),
            'body' => $a['transcript'] ?? $call?->body,
            'data' => $data,
        ];

        if ($call) {
            $call->fill($values);
            $call->created_at = $at;
            $call->save();
        } else {
            $call = new Communication($values + ['request_key' => $key]);
            $call->created_at = $at;
            $call->save();
        }
        if ($code = CallOutcomes::fromText($a['outcome'] ?? null)) {
            CallOutcomes::set($call, $code, 'ai', ['reason' => 'Reported by '.($c->clientName ?: 'the calling app').': '.mb_substr((string) $a['outcome'], 0, 200)]);
        } else {
            CallOutcomes::fromStatus($call);
        }

        if (! empty($a['follow_up']) && empty($data['follow_up_task_id'])) {
            $previous = $c->undo;
            $task = app(Activities::class)->createTask($a['follow_up'] + ['contact_id' => $person->id, 'company_id' => $companyId] + ($opportunity ? ['opportunity_id' => $opportunity['id']] : []), $c);
            $c->undo = $previous;
            $call->data = $call->data + ['follow_up_task_id' => $task['id']];
            $call->save();
        }

        if (in_array(CallOutcomes::of($call)['code'] ?? null, CallOutcomes::CONTACTED, true)) {
            DB::table('workspace_lead_profiles')->where('organization_id', $companyId)
                ->where(fn ($q) => $q->whereNull('last_contact_at')->orWhere('last_contact_at', '<', $at))->update(['last_contact_at' => $at]);
        }

        return [
            'ok' => true,
            'action' => $call->wasRecentlyCreated ? 'created' : 'updated',
            'entity' => 'call',
            'id' => $call->id,
            'call' => $this->presentCall($call->fresh()),
            'contact' => ['id' => $person->id, 'name' => $person->name, 'created' => $created],
            'company_id' => $companyId,
            'opportunity' => $opportunity,
            'follow_up_task_id' => $call->data['follow_up_task_id'] ?? null,
            'url' => route('admin.workspace.leads.view', $companyId).'#calls',
            'changes' => ['call' => ['from' => null, 'to' => $a['external_id']]],
        ];
    }

    /** Finds the contact for a call, or creates them (and their company). */
    protected function person(array $contact, array $a, Context $c): array
    {
        if (! empty($contact['id'])) {
            $person = $this->contact((int) $contact['id']);
        } else {
            $phone = $contact['phone'] ?? (($a['direction'] ?? 'outbound') === 'inbound' ? ($a['from_number'] ?? null) : ($a['to_number'] ?? null));
            $emails = ! empty($contact['email']) ? [$contact['email']] : [];
            $phones = $phone ? [$phone] : [];
            $existing = ($phones ? app(Contacts::class)->duplicateOf([], $phones) : null) ?? ($emails ? app(Contacts::class)->duplicateOf($emails, []) : null);
            if ($existing) {
                abort_unless($this->userIds() === null || in_array($existing->user_id, $this->userIds()), 403, 'This caller is a contact outside your access.');
                $person = $existing;
            } else {
                abort_if(! $phones && ! $emails, 422, 'Say who the call was with: contact.id, contact.phone, contact.email, or the to_number / from_number.');
                $name = trim((string) ($contact['name'] ?? '')) ?: ($phone ?: $contact['email']);
                $result = app(Contacts::class)->create(array_filter([
                    'name' => $name, 'email' => $contact['email'] ?? null, 'phone' => $phone,
                    'job_title' => $contact['job_title'] ?? null, 'company_name' => trim((string) ($contact['company'] ?? '')) ?: $name,
                ]), $c, false);

                return [$this->contact($result['id']), true];
            }
        }

        if (! $person->organization_id) {
            $companyId = app(Contacts::class)->companyFor(['company_name' => trim((string) ($contact['company'] ?? '')) ?: $person->name], $person->user_id ?: $c->user->id);
            DB::table('persons')->where('id', $person->id)->update(['organization_id' => $companyId]);
            $person->organization_id = $companyId;
        }

        return [$person, false];
    }

    /** Moves the contact's open opportunity in the pipeline to the stage, or creates one there. */
    protected function placeInPipeline($person, array $p, Context $c): array
    {
        $deals = app(Deals::class);
        $pipelineId = (int) ($p['pipeline_id'] ?? (DB::table('lead_pipelines')->where('is_default', 1)->value('id') ?? DB::table('lead_pipelines')->orderBy('id')->value('id')));
        abort_unless(DB::table('lead_pipelines')->where('id', $pipelineId)->exists(), 422, 'Unknown pipeline_id. Call list_pipelines.');
        $stage = $p['stage_id'] ?? $p['stage'] ?? null;
        $previous = $c->undo;

        $open = $this->deals()->where('person_id', $person->id)->where('lead_pipeline_id', $pipelineId)
            ->whereNotIn('lead_pipeline_stage_id', DB::table('lead_pipeline_stages')->select('id')->whereIn('code', ['won', 'lost']))->latest('id')->first();

        if ($open) {
            $result = $deals->update(array_filter(['opportunity_id' => $open->id, 'pipeline_id' => $pipelineId, 'stage' => $stage !== null ? (string) $stage : null, 'value' => $p['value'] ?? null, 'reason' => 'Set by the BlackSync calling app'], fn ($v) => $v !== null), $c);
            $id = $open->id;
            $action = $result['action'] ?? 'updated';
        } else {
            $company = $person->organization_id ? DB::table('organizations')->where('id', $person->organization_id)->value('name') : null;
            $result = $deals->create(array_filter([
                'title' => $p['opportunity_title'] ?? ($company ?: $person->name),
                'contact_id' => $person->id, 'pipeline_id' => $pipelineId, 'stage' => $stage !== null ? (string) $stage : null,
                'value' => $p['value'] ?? null, 'source' => 'BlackSync AI calling',
            ], fn ($v) => $v !== null), $c, false);
            $id = $result['id'];
            $action = $result['action'];
        }
        $c->undo = $previous;
        $deal = $this->deal($id);

        return ['id' => $deal->id, 'title' => $deal->title, 'action' => $action, 'pipeline_id' => $deal->lead_pipeline_id, 'pipeline' => $deal->pipeline?->name,
            'stage_id' => $deal->lead_pipeline_stage_id, 'stage' => $deal->stage?->name, 'value' => (float) $deal->lead_value, 'url' => route('admin.leads.view', $deal->id)];
    }

    protected function calls(array $a)
    {
        $query = Communication::query()->with('user:id,name')->where('kind', 'call')->latest()->limit($a['limit'] ?? 50);
        $this->visibleCalls($query);
        if (! empty($a['contact_id'])) {
            $person = $this->contact((int) $a['contact_id']);
            $digits = collect($person->contact_numbers ?? [])->map(fn ($p) => substr(preg_replace('/\D+/', '', $p['value'] ?? ''), -10))->filter(fn ($d) => strlen($d) >= 7)->values();
            $query->where(fn ($q) => $q->where('data->contact_id', $person->id)->orWhere(fn ($q) => $q->where('organization_id', $person->organization_id)
                ->where(fn ($q) => $digits->each(fn ($d) => $q->orWhere('to_number', 'like', '%'.$d)->orWhere('from_number', 'like', '%'.$d)))));
        }
        if (! empty($a['phone']) && strlen($digits = substr(preg_replace('/\D+/', '', $a['phone']), -10)) >= 7) {
            $query->where(fn ($q) => $q->where('to_number', 'like', '%'.$digits)->orWhere('from_number', 'like', '%'.$digits));
        }

        return $query->when(! empty($a['company_id']), fn ($q) => $q->where('organization_id', $a['company_id']))
            ->when(! empty($a['since']), fn ($q) => $q->where('created_at', '>=', Carbon::parse($a['since'])->setTimezone(config('app.timezone'))))
            ->when(! empty($a['only_app']), fn ($q) => $q->where('request_key', 'like', self::KEY.'%'))
            ->get();
    }

    protected function find(array $a): Communication
    {
        abort_if(empty($a['call_id']) && empty($a['external_id']), 422, 'Give call_id or external_id.');
        $query = Communication::query()->with('user:id,name')->where('kind', 'call');
        $this->visibleCalls($query);

        return ! empty($a['call_id']) ? $query->findOrFail($a['call_id']) : $query->where('request_key', self::KEY.$a['external_id'])->firstOrFail();
    }

    public function presentCall(Communication $call, bool $full = false): array
    {
        $data = $call->data ?? [];
        $result = [
            'id' => $call->id,
            'external_id' => $data['external_id'] ?? null,
            'source' => $data['source'] ?? 'crm',
            'direction' => $call->direction === 'inbound' ? 'inbound' : 'outbound',
            'status' => $call->status,
            'started_at' => $this->date($call->created_at),
            'duration_seconds' => isset($data['duration_seconds']) ? (int) $data['duration_seconds'] : null,
            'from_number' => $call->from_number,
            'to_number' => $call->to_number,
            'company_id' => $call->organization_id,
            'contact_id' => $data['contact_id'] ?? null,
            'opportunity_id' => $data['opportunity_id'] ?? null,
            'user' => $call->user?->name,
            'agent_name' => $data['agent_name'] ?? null,
            'recording_url' => $data['recording_url'] ?? null,
            'summary' => $data['analysis']['summary'] ?? null,
            'outcome' => $data['analysis']['outcome'] ?? (CallOutcomes::of($call)['label'] ?? null),
            'outcome_code' => CallOutcomes::of($call)['code'] ?? null,
            'outcome_label' => CallOutcomes::of($call)['label'] ?? null,
            'next_steps' => $data['analysis']['next_steps'] ?? [],
            'has_transcript' => filled($call->body),
            'follow_up_task_id' => $data['follow_up_task_id'] ?? null,
            'url' => $call->organization_id ? route('admin.workspace.leads.view', $call->organization_id).'#calls' : null,
        ];
        if ($full) {
            $result['transcript'] = $call->body;
        }

        return $result;
    }

    protected function queue(array $a): array
    {
        $cutoff = ! empty($a['not_called_days']) ? now()->subDays((int) $a['not_called_days']) : null;
        $openStages = DB::table('lead_pipeline_stages')->select('id')->whereIn('code', ['won', 'lost']);
        $query = $this->contacts()->with('organization')->select('persons.*')
            ->whereNotNull('persons.contact_numbers')->where('persons.contact_numbers', '!=', '[]')->whereNotNull('persons.organization_id');

        if (! empty($a['pipeline_id']) || ! empty($a['stage_id'])) {
            $query->whereIn('persons.id', $this->deals()->select('person_id')->whereNotIn('lead_pipeline_stage_id', $openStages)
                ->when(! empty($a['pipeline_id']), fn ($q) => $q->where('lead_pipeline_id', $a['pipeline_id']))
                ->when(! empty($a['stage_id']), fn ($q) => $q->where('lead_pipeline_stage_id', $a['stage_id'])));
        }
        if (! empty($a['status'])) {
            $query->whereIn('persons.organization_id', DB::table('workspace_organization_statuses as os')->join('workspace_lead_statuses as st', 'st.id', '=', 'os.lead_status_id')->where('st.name', $a['status'])->select('os.organization_id'));
        }
        if (! empty($a['query'])) {
            $like = $this->like($a['query']);
            $query->where(fn ($q) => $q->where('persons.name', 'like', $like)->orWhere('persons.contact_numbers', 'like', $like)
                ->orWhereIn('persons.organization_id', DB::table('organizations')->select('id')->where('name', 'like', $like)));
        }
        if ($cutoff) {
            $query->whereNotIn('persons.organization_id', DB::table('workspace_communications')->select('organization_id')->where('kind', 'call')->where('created_at', '>=', $cutoff));
        }

        $people = $query->orderBy('persons.updated_at', 'desc')->limit($a['limit'] ?? 50)->get();
        $companyIds = $people->pluck('organization_id')->unique()->values();
        $statuses = DB::table('workspace_organization_statuses as os')->join('workspace_lead_statuses as st', 'st.id', '=', 'os.lead_status_id')->whereIn('os.organization_id', $companyIds)->pluck('st.name', 'os.organization_id');
        $profiles = DB::table('workspace_lead_profiles')->whereIn('organization_id', $companyIds)->get(['organization_id', 'last_contact_at', 'next_follow_up_at'])->keyBy('organization_id');
        $lastCalls = DB::table('workspace_communications')->where('kind', 'call')->whereIn('organization_id', $companyIds)->groupBy('organization_id')->pluck(DB::raw('MAX(created_at)'), 'organization_id');
        $deals = $this->deals()->with(['stage', 'pipeline'])->whereIn('person_id', $people->pluck('id'))->whereNotIn('lead_pipeline_stage_id', $openStages)
            ->when(! empty($a['pipeline_id']), fn ($q) => $q->where('lead_pipeline_id', $a['pipeline_id']))->latest('id')->get()->groupBy('person_id');

        return $people->map(function ($person) use ($statuses, $profiles, $lastCalls, $deals) {
            $deal = $deals->get($person->id)?->first();

            return [
                'contact_id' => $person->id,
                'name' => $person->name,
                'job_title' => $person->job_title,
                'phones' => collect($person->contact_numbers ?? [])->pluck('value')->filter()->values()->all(),
                'emails' => collect($person->emails ?? [])->pluck('value')->filter()->values()->all(),
                'company' => ['id' => $person->organization_id, 'name' => $person->organization?->name, 'status' => $statuses[$person->organization_id] ?? null],
                'opportunity' => $deal ? ['id' => $deal->id, 'title' => $deal->title, 'pipeline_id' => $deal->lead_pipeline_id, 'pipeline' => $deal->pipeline?->name, 'stage_id' => $deal->lead_pipeline_stage_id, 'stage' => $deal->stage?->name, 'value' => (float) $deal->lead_value] : null,
                'last_call_at' => $this->date($lastCalls[$person->organization_id] ?? null),
                'last_contact_at' => $this->date($profiles[$person->organization_id]->last_contact_at ?? null),
                'next_follow_up_at' => $this->date($profiles[$person->organization_id]->next_follow_up_at ?? null),
                'url' => route('admin.workspace.leads.view', $person->organization_id),
            ];
        })->all();
    }

    protected function visibleCalls($query): void
    {
        if ($this->userIds() !== null) {
            $query->whereIn('organization_id', $this->companies()->select('organizations.id'));
        }
    }

    protected function visibleCompany(?int $id): bool
    {
        return $id !== null && ($this->userIds() === null || $this->companies()->whereKey($id)->exists());
    }

    protected function firstPhone($person): ?string
    {
        return collect($person->contact_numbers ?? [])->pluck('value')->filter()->first();
    }
}
