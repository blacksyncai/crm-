<?php

namespace Webkul\Workspace\Ai;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Lead\Repositories\SourceRepository;
use Webkul\Lead\Repositories\TypeRepository;
use Webkul\Workspace\Models\TaskState;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Repositories\TaskStateRepository;
use Webkul\Workspace\Services\TaskBoard;

/**
 * Jarvis's changes to the CRM. propose() only describes a change as a form; nothing is
 * written until the person presses Confirm, which sends the form to perform(). perform()
 * trusts nothing from the proposal: it checks permission, visibility and every value again.
 * It never deletes, sends or spends.
 */
class AgentActions
{
    public const ACTIONS = ['create_lead', 'update_lead', 'create_contact', 'update_contact', 'add_note', 'log_call', 'create_deal', 'update_deal', 'schedule_follow_up', 'update_task', 'create_pipeline'];

    public const TITLES = [
        'create_lead' => 'Create a lead', 'update_lead' => 'Update the lead', 'create_contact' => 'Add a contact',
        'update_contact' => 'Update a contact', 'add_note' => 'Add a note', 'log_call' => 'Log a call',
        'create_deal' => 'Create a deal', 'update_deal' => 'Update a deal', 'schedule_follow_up' => 'Schedule a follow-up', 'update_task' => 'Reschedule or complete a task', 'create_pipeline' => 'Create a pipeline',
    ];

    /** Actions that work on an existing lead. */
    protected const NEEDS_LEAD = ['update_lead', 'create_contact', 'update_contact', 'add_note', 'log_call', 'create_deal', 'update_deal'];

    public function allowed($user): bool
    {
        return (bool) ($user && $user->status && ($user->role?->permission_type === 'all' || $user->hasPermission('workspace.edit')));
    }

    /** Guesses the action from the wording alone (used without the AI model, and to check it). */
    public static function guess(string $text): ?string
    {
        $t = Str::lower($text);

        return match (true) {
            (bool) preg_match('/\b(log|logged|record)\b.*\bcall\b|\b(i|we) (just )?(called|spoke (to|with)|talked (to|with))\b/', $t) => 'log_call',
            (bool) preg_match('/\b(add|new|create|make)\b.*\b(note)\b|^note[:\s]/', $t) => 'add_note',
            (bool) preg_match('/\b(add|new|create)\b.*\b(deal|opportunity)\b/', $t) => 'create_deal',
            (bool) preg_match('/\b(move|update|change|set|mark)\b.*\b(deal|opportunity|stage|value)\b|\bmark\b.*\b(won|lost)\b/', $t) => 'update_deal',
            (bool) preg_match('/\b(add|new|create)\b.*\b(contact|person)\b/', $t) => 'create_contact',
            (bool) preg_match('/\b(update|change|set|fix)\b.*\b(email|phone|number|title|job)\b/', $t) => 'update_contact',
            (bool) preg_match('/\b(add|new|create)\b.*\b(lead|company|client|account)\b/', $t) => 'create_lead',
            (bool) preg_match('/\b(rename|update|change|set)\b.*\b(lead|company|status)\b/', $t) => 'update_lead',
            (bool) preg_match('/\b(schedule|book|set up|plan)\b.*\b(call|meeting|follow[- ]?up)\b|\bfollow[- ]?up\b.*\b(on|next|tomorrow|monday|tuesday|wednesday|thursday|friday)\b/', $t) => 'schedule_follow_up',
            default => null,
        };
    }

    /**
     * The form for a change: what Jarvis understood, every value editable.
     *
     * @param  array<string, mixed>  $values  what the request said (from the AI model, may be empty)
     */
    public function propose(string $action, array $values, ?Organization $lead, string $text): array
    {
        $v = fn (string $key) => is_scalar($values[$key] ?? null) ? trim((string) $values[$key]) : '';
        if (in_array($action, self::NEEDS_LEAD, true) && ! $lead) {
            return ['error' => 'Which lead is this for? Say the company or contact name as it appears in the CRM.'];
        }
        $lead?->loadMissing('persons');
        $people = $lead ? $lead->persons->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->values()->all() : [];
        $person = $lead ? $this->personIn($lead, $v('contact_name') ?: $text) : null;
        $deals = $lead ? $this->deals($lead) : collect();
        $deal = $deals->first(fn ($d) => $v('deal_title') !== '' && Str::contains(Str::lower($d->title), Str::lower($v('deal_title')))) ?? $deals->first();
        $due = $v('date') ?: (Agent::dueIn($text) ?? '');

        $fields = match ($action) {
            'create_lead' => [
                $this->field('name', 'Company', 'text', $v('name') ?: $v('company'), true),
                $this->field('contact_name', 'Contact name', 'text', $v('contact_name')),
                $this->field('contact_email', 'Email', 'email', $v('email')),
                $this->field('contact_phone', 'Phone', 'tel', $v('phone')),
                $this->field('deal_title', 'Deal (optional)', 'text', $v('deal_title')),
                $this->field('deal_value', 'Deal value', 'number', $this->number($v('value'))),
            ],
            'update_lead' => [
                $this->field('name', 'Company name', 'text', $v('name') ?: $lead->name, true),
                $this->field('status_id', 'Status', 'select', (string) ($this->statusId($v('status')) ?? DB::table('workspace_organization_statuses')->where('organization_id', $lead->id)->value('status_id') ?? ''), false,
                    app(LeadStatusRepository::class)->ordered()->map(fn ($s) => ['value' => $s->id, 'label' => $s->name])->prepend(['value' => '', 'label' => 'No status'])->values()->all()),
            ],
            'create_contact' => [
                $this->field('name', 'Name', 'text', $v('contact_name') ?: $v('name'), true),
                $this->field('email', 'Email', 'email', $v('email')),
                $this->field('phone', 'Phone', 'tel', $v('phone')),
                $this->field('job_title', 'Job title', 'text', $v('job_title')),
            ],
            'update_contact' => [
                $this->field('person_id', 'Contact', 'select', (string) ($person?->id ?? ($people[0]['value'] ?? '')), true, $people),
                $this->field('email', 'New email', 'email', $v('email')),
                $this->field('phone', 'New phone', 'tel', $v('phone')),
                $this->field('job_title', 'Job title', 'text', $v('job_title')),
            ],
            'add_note' => [
                $this->field('note', 'Note', 'textarea', $v('note') ?: $v('summary') ?: $this->stripCommand($text, $lead?->name), true),
            ],
            'log_call' => [
                $this->field('person_id', 'With', 'select', (string) ($person?->id ?? ''), false, array_merge([['value' => '', 'label' => 'Someone at '.$lead->name]], $people)),
                $this->field('direction', 'Direction', 'select', preg_match('/\b(called me|called us|called in|rang me|inbound|they called|(he|she) called|returned my call|call(ed)? back)\b/i', $text) ? 'inbound' : 'outbound', true, [['value' => 'outbound', 'label' => 'I called them'], ['value' => 'inbound', 'label' => 'They called me']]),
                $this->field('summary', 'What happened', 'textarea', $v('summary') ?: $v('note') ?: $this->stripCommand($text, $lead?->name), true),
            ],
            'create_deal' => [
                $this->field('title', 'Deal', 'text', $v('deal_title') ?: $lead->name.' deal', true),
                $this->field('value', 'Value', 'number', $this->number($v('value'))),
                $this->field('expected_close_date', 'Expected close', 'date', $this->date($v('close_date'))),
                $people
                    ? $this->field('person_id', 'Contact', 'select', (string) ($person?->id ?? $people[0]['value']), true, $people)
                    : $this->field('contact_name', 'Contact name (a deal needs one)', 'text', $v('contact_name'), true),
            ],
            'update_deal' => $deals->isEmpty() ? null : [
                $this->field('deal_id', 'Deal', 'select', (string) $deal->id, true, $deals->map(fn ($d) => ['value' => $d->id, 'label' => $d->title.($d->lead_value ? ' ($'.number_format((float) $d->lead_value).')' : '')])->values()->all()),
                $this->field('stage_id', 'Stage', 'select', (string) ($this->stageId($deal, $v('stage')) ?? $deal->lead_pipeline_stage_id), false,
                    DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $deal->lead_pipeline_id)->orderBy('sort_order')->get(['id', 'name'])->map(fn ($s) => ['value' => $s->id, 'label' => $s->name])->all()),
                $this->field('value', 'Value', 'number', $this->number($v('value')) ?: (string) (float) $deal->lead_value),
                $this->field('expected_close_date', 'Expected close', 'date', $this->date($v('close_date')) ?: ($deal->expected_close_date ? Carbon::parse($deal->expected_close_date)->toDateString() : '')),
            ],
            'update_task' => ($tasks = $this->openTasks($values['user'] ?? null, $lead, (int) $v('task_id')))->isEmpty() ? null : [
                $this->field('task_id', 'Task', 'select', (string) ($tasks->firstWhere('id', (int) $v('task_id'))?->id ?? $tasks->first()->id), true,
                    $tasks->map(fn ($t) => ['value' => $t->id, 'label' => Str::limit(($t->title ?: ucfirst($t->type)), 60).($t->schedule_from ? ' · '.Carbon::parse($t->schedule_from)->format('M j') : '')])->values()->all()),
                $this->field('date', 'New date', 'date', $this->date($v('date'))),
                $this->field('time', 'Time (optional)', 'time', preg_match('/^\d{1,2}:\d{2}$/', $v('time')) ? $v('time') : ''),
                $this->field('done', 'Mark done', 'select', in_array(Str::lower($v('done')), ['1', 'yes', 'true'], true) ? 'yes' : 'no', true, [['value' => 'no', 'label' => 'No, keep it open'], ['value' => 'yes', 'label' => 'Yes, it\'s done']]),
            ],
            'create_pipeline' => [
                $this->field('name', 'Pipeline name', 'text', mb_substr($v('name') ?: $v('pipeline'), 0, 80), true),
                $this->field('stages', 'Stages, one per line, in order', 'textarea', implode("\n", $this->stageList($values['stages'] ?? '')), true),
                $this->field('won', 'Won stage', 'text', $v('won') ?: 'Won', true),
                $this->field('lost', 'Lost stage', 'text', $v('lost') ?: 'Lost', true),
                $this->field('make_default', 'Make it the main pipeline', 'select', in_array(Str::lower($v('make_default')), ['0', 'no', 'false'], true) ? 'no' : 'yes', true, [['value' => 'yes', 'label' => 'Yes, use it on the board and Home'], ['value' => 'no', 'label' => 'No, add it alongside']]),
            ],
            'schedule_follow_up' => [
                $this->field('kind', 'Type', 'select', in_array($v('kind'), ['call', 'meeting'], true) ? $v('kind') : (Str::contains(Str::lower($text), 'meeting') ? 'meeting' : (! Str::contains(Str::lower($text), 'remind') && preg_match('/\b(call|ring|phone)\b/i', $text) ? 'call' : 'task')), true,
                    [['value' => 'task', 'label' => 'Task'], ['value' => 'call', 'label' => 'Call'], ['value' => 'meeting', 'label' => 'Meeting']]),
                $this->field('title', 'What', 'text', $v('title') ?: Agent::taskTitle($text), true),
                $this->field('date', 'Date', 'date', $this->date($due) ?: now()->addDay()->toDateString(), true),
                $this->field('time', 'Time (optional)', 'time', preg_match('/^\d{1,2}:\d{2}$/', $v('time')) ? $v('time') : ''),
                ...($lead ? [] : [$this->field('lead_name', 'For lead (optional)', 'text', $v('lead_name') ?: $v('company'))]),
            ],
        };
        if ($fields === null && $action === 'update_task') {
            return ['error' => 'There are no open tasks'.($lead ? ' on '.$lead->name : '').' to change.'];
        }
        if ($fields === null) {
            return ['error' => $lead->name.' has no deals yet. Say "create a deal for '.$lead->name.'" to add one.'];
        }

        return [
            'action' => $action,
            'title' => self::TITLES[$action],
            'lead' => $lead?->name,
            'lead_url' => $lead ? route('admin.workspace.leads.view', $lead->id) : null,
            'organization_id' => $lead?->id,
            'fields' => $fields,
        ];
    }

    /**
     * Makes the confirmed change.
     *
     * @return array{message: string, url: ?string}
     */
    public function perform(string $action, array $input, $user, ?array $ownerIds): array
    {
        abort_unless(in_array($action, self::ACTIONS, true), 422, 'Unknown action.');
        abort_unless($this->allowed($user), 403, 'Your role can\'t change records. Ask an admin for edit access.');
        $lead = null;
        if (in_array($action, self::NEEDS_LEAD, true) || ! empty($input['organization_id'])) {
            $lead = Organization::query()->find((int) ($input['organization_id'] ?? 0));
            abort_unless($lead, 422, 'That lead no longer exists.');
            abort_if($ownerIds !== null && ! in_array($lead->user_id, $ownerIds), 403, 'That lead isn\'t one you can change.');
        }
        $url = $lead ? route('admin.workspace.leads.view', $lead->id) : null;
        $check = fn (array $rules) => Validator::make($input, $rules)->validate();

        return DB::transaction(function () use ($action, $user, $lead, $url, $check, $ownerIds) {
            switch ($action) {
                case 'create_pipeline':
                    abort_unless($user->role?->permission_type === 'all', 403, 'Only an admin can create pipelines.');
                    $data = $check(['name' => 'required|string|max:80', 'stages' => 'required|string|max:2000', 'won' => 'required|string|max:60', 'lost' => 'required|string|max:60', 'make_default' => 'required|in:yes,no']);
                    $stages = $this->stageList($data['stages']);
                    abort_if(count($stages) < 1 || count($stages) > 15, 422, 'Give between 1 and 15 stages, one per line.');
                    abort_if(DB::table('lead_pipelines')->where('name', trim($data['name']))->exists(), 422, 'A pipeline with that name already exists.');
                    $id = DB::table('lead_pipelines')->insertGetId(['name' => trim($data['name']), 'is_default' => 0, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
                    $order = 1;
                    $codes = [];
                    foreach ($stages as $stage) {
                        $code = Str::slug($stage) ?: 'stage-'.$order;
                        $code = in_array($code, $codes, true) || in_array($code, ['won', 'lost'], true) ? $code.'-'.$order : $code;
                        $codes[] = $code;
                        DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => $stage, 'code' => $code, 'sort_order' => $order, 'probability' => min(90, $order * 15)]);
                        $order++;
                    }
                    DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => trim($data['won']), 'code' => 'won', 'sort_order' => $order++, 'probability' => 100]);
                    DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => trim($data['lost']), 'code' => 'lost', 'sort_order' => $order, 'probability' => 0]);
                    if ($data['make_default'] === 'yes') {
                        DB::table('lead_pipelines')->where('id', '!=', $id)->update(['is_default' => 0]);
                        DB::table('lead_pipelines')->where('id', $id)->update(['is_default' => 1]);
                    }

                    return ['message' => 'Created the '.trim($data['name']).' pipeline with '.count($stages).' stages plus '.trim($data['won']).' and '.trim($data['lost']).'.', 'url' => route('admin.workspace.opportunities.index', ['pipeline' => $id])];

                case 'create_lead':
                    $data = $check(['name' => 'required|string|max:255|unique:organizations,name', 'contact_name' => 'nullable|string|max:255', 'contact_email' => 'nullable|email|max:255', 'contact_phone' => 'nullable|string|max:50', 'deal_title' => 'nullable|string|max:255', 'deal_value' => 'nullable|numeric|min:0']);
                    $org = $this->newOrganization($data['name'], $user->id);
                    $person = ! empty($data['contact_name']) ? $this->newPerson($org, $data['contact_name'], $data['contact_email'] ?? null, $data['contact_phone'] ?? null, null, $user->id) : null;
                    if ($person && ! empty($data['deal_title'])) {
                        $this->newDeal($person->id, $data['deal_title'], (float) ($data['deal_value'] ?? 0), null, $user->id);
                    }

                    return ['message' => 'Created '.$org->name.'.', 'url' => route('admin.workspace.leads.view', $org->id)];

                case 'update_lead':
                    $data = $check(['name' => 'required|string|max:255|unique:organizations,name,'.$lead->id, 'status_id' => 'nullable|integer|exists:workspace_lead_statuses,id']);
                    if ($data['name'] !== $lead->name) {
                        Event::dispatch('contacts.organization.update.before', $lead->id);
                        $updated = app(OrganizationRepository::class)->update(['entity_type' => 'organizations', 'name' => $data['name']], $lead->id, ['name']);
                        Event::dispatch('contacts.organization.update.after', $updated);
                    }
                    if (array_key_exists('status_id', $data)) {
                        app(LeadStatusRepository::class)->assign([$lead->id], $data['status_id'] ? (int) $data['status_id'] : null);
                    }

                    return ['message' => 'Updated '.$data['name'].'.', 'url' => $url];

                case 'create_contact':
                    $data = $check(['name' => 'required|string|max:255', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:50', 'job_title' => 'nullable|string|max:255']);
                    $person = $this->newPerson($lead, $data['name'], $data['email'] ?? null, $data['phone'] ?? null, $data['job_title'] ?? null, $user->id);

                    return ['message' => 'Added '.$person->name.' to '.$lead->name.'.', 'url' => $url];

                case 'update_contact':
                    $data = $check(['person_id' => 'required|integer', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:50', 'job_title' => 'nullable|string|max:255']);
                    $person = $lead->persons()->whereKey($data['person_id'])->first();
                    abort_unless($person, 422, 'Choose a contact at '.$lead->name.'.');
                    $changes = ['entity_type' => 'persons', 'user_id' => $person->user_id];
                    $codes = [];
                    if (! empty($data['email'])) {
                        $changes['emails'] = $this->putFirst((array) $person->emails, $data['email']);
                        $codes[] = 'emails';
                    }
                    if (! empty($data['phone'])) {
                        $changes['contact_numbers'] = $this->putFirst((array) $person->contact_numbers, $data['phone']);
                        $codes[] = 'contact_numbers';
                    }
                    if (! empty($data['job_title'])) {
                        $changes['job_title'] = $data['job_title'];
                        $codes[] = 'job_title';
                    }
                    if (! $codes) {
                        throw ValidationException::withMessages(['email' => 'Give a new email, phone or job title.']);
                    }
                    Event::dispatch('contacts.person.update.before', $person->id);
                    $updated = app(PersonRepository::class)->update($changes, $person->id, $codes);
                    Event::dispatch('contacts.person.update.after', $updated);

                    return ['message' => 'Updated '.$person->name.'.', 'url' => $url];

                case 'add_note':
                    $data = $check(['note' => 'required|string|max:65000']);
                    $this->activity('note', 'Note', $data['note'], null, true, $lead, null, $user->id);

                    return ['message' => 'Note added to '.$lead->name.'.', 'url' => $url];

                case 'log_call':
                    $data = $check(['person_id' => 'nullable|integer', 'direction' => 'required|in:outbound,inbound', 'summary' => 'required|string|max:65000']);
                    $person = ! empty($data['person_id']) ? $lead->persons()->whereKey($data['person_id'])->first() : null;
                    $title = ($data['direction'] === 'inbound' ? 'Call from ' : 'Call with ').($person?->name ?? $lead->name);
                    $this->activity('call', $title, $data['summary'], now(), true, $lead, $person?->id, $user->id);

                    return ['message' => 'Call logged on '.$lead->name.'.', 'url' => $url];

                case 'create_deal':
                    $data = $check(['title' => 'required|string|max:255', 'value' => 'nullable|numeric|min:0', 'expected_close_date' => 'nullable|date', 'person_id' => 'nullable|integer', 'contact_name' => 'nullable|string|max:255']);
                    $person = ! empty($data['person_id']) ? $lead->persons()->whereKey($data['person_id'])->first() : null;
                    if (! $person && ! empty($data['contact_name'])) {
                        $person = $this->newPerson($lead, $data['contact_name'], null, null, null, $user->id);
                    }
                    abort_unless($person, 422, 'A deal needs a contact. Choose or name one.');
                    $deal = $this->newDeal($person->id, $data['title'], (float) ($data['value'] ?? 0), $data['expected_close_date'] ?? null, $user->id);
                    abort_unless($deal, 422, 'There\'s no sales pipeline set up yet, so the deal couldn\'t be created.');

                    return ['message' => 'Deal "'.$deal->title.'" created.', 'url' => $url];

                case 'update_deal':
                    $data = $check(['deal_id' => 'required|integer', 'stage_id' => 'nullable|integer', 'value' => 'nullable|numeric|min:0', 'expected_close_date' => 'nullable|date']);
                    $deal = $this->deals($lead)->firstWhere('id', (int) $data['deal_id']);
                    abort_unless($deal, 422, 'Choose one of '.$lead->name.'\'s deals.');
                    $changes = ['entity_type' => 'leads'];
                    if (! empty($data['stage_id']) && (int) $data['stage_id'] !== (int) $deal->lead_pipeline_stage_id) {
                        abort_unless(DB::table('lead_pipeline_stages')->where('id', $data['stage_id'])->where('lead_pipeline_id', $deal->lead_pipeline_id)->exists(), 422, 'Choose a stage in this deal\'s pipeline.');
                        $changes['lead_pipeline_stage_id'] = (int) $data['stage_id'];
                    }
                    if (isset($data['value']) && (float) $data['value'] !== (float) $deal->lead_value) {
                        $changes['lead_value'] = (float) $data['value'];
                    }
                    if (! empty($data['expected_close_date'])) {
                        $changes['expected_close_date'] = $data['expected_close_date'];
                    }
                    if (count($changes) === 1) {
                        return ['message' => 'Nothing to change on "'.$deal->title.'".', 'url' => $url];
                    }
                    Event::dispatch('lead.update.before', $deal->id);
                    $updated = app(LeadRepository::class)->update($changes, $deal->id, array_keys(array_diff_key($changes, ['entity_type' => 1])));
                    Event::dispatch('lead.update.after', $updated);

                    return ['message' => 'Updated "'.$deal->title.'".', 'url' => $url];

                case 'update_task':
                    $data = $check(['task_id' => 'required|integer', 'date' => 'nullable|date', 'time' => ['nullable', 'regex:/^\d{1,2}:\d{2}$/'], 'done' => 'required|in:yes,no']);
                    $task = Activity::query()->whereIn('type', ['call', 'meeting', TaskBoard::TYPE])->find((int) $data['task_id']);
                    abort_unless($task, 422, 'That task no longer exists.');
                    abort_unless((int) $task->user_id === (int) $user->id || ($ownerIds !== null ? in_array($task->user_id, $ownerIds) : true), 403, 'That task isn\'t one you can change.');
                    if (! empty($data['date'])) {
                        $from = Carbon::parse($data['date'].' '.($data['time'] ?: ($task->schedule_from ? Carbon::parse($task->schedule_from)->format('H:i') : '17:00')));
                        $length = $task->schedule_from && $task->schedule_to ? Carbon::parse($task->schedule_from)->diffInMinutes(Carbon::parse($task->schedule_to)) : 30;
                        $task->schedule_from = $from;
                        $task->schedule_to = $from->copy()->addMinutes(max(0, (int) $length));
                    }
                    if ($data['done'] === 'yes') {
                        $task->is_done = 1;
                    }
                    $task->save();
                    if ($data['done'] === 'yes' && $task->type === TaskBoard::TYPE) {
                        app(TaskBoard::class)->complete($task, $user->id);
                    }

                    return ['message' => ($data['done'] === 'yes' ? 'Marked done' : 'Moved').': '.($task->title ?: 'task').(! empty($data['date']) ? ' · '.Carbon::parse($task->schedule_from)->format('D M j') : '').'.', 'url' => route('admin.workspace.tasks.index')];

                case 'schedule_follow_up':
                    $data = $check(['kind' => 'required|in:task,call,meeting', 'title' => 'required|string|max:255', 'date' => 'required|date', 'time' => ['nullable', 'regex:/^\d{1,2}:\d{2}$/'], 'lead_name' => 'nullable|string|max:255']);
                    // A lead named on the card (often one created a moment ago from another card): link it.
                    if (! $lead && ! empty($data['lead_name'])) {
                        $lead = Organization::query()->where('name', trim($data['lead_name']))->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds))->first();
                        abort_unless($lead, 422, 'There is no lead called "'.trim($data['lead_name']).'" yet. Confirm the new lead first, or clear the lead name.');
                        $url = route('admin.workspace.leads.view', $lead->id);
                    }
                    $when = Carbon::parse($data['date'].' '.($data['time'] ?: '17:00'));
                    if ($data['kind'] === 'task') {
                        $activity = $this->activity(TaskBoard::TYPE, $data['title'], null, $when, false, $lead, null, $user->id);
                        app(TaskBoard::class)->state($activity)->fill([
                            'status' => 'todo', 'priority' => 'normal', 'points' => TaskState::DEFAULT_POINTS['normal'],
                            'position' => (int) app(TaskStateRepository::class)->getModel()->newQuery()->min('position') - 1, 'created_by' => $user->id,
                        ])->save();
                    } else {
                        $this->activity($data['kind'], $data['title'], null, $when, false, $lead, null, $user->id);
                    }

                    return ['message' => ucfirst($data['kind']).' scheduled for '.$when->format('D M j'.($data['time'] ? ', g:i A' : '')).'.', 'url' => $url ?? route('admin.workspace.tasks.index')];
            }
        });
    }

    protected function field(string $name, string $label, string $type, string $value, bool $required = false, ?array $options = null): array
    {
        return array_filter(['name' => $name, 'label' => $label, 'type' => $type, 'value' => $value, 'required' => $required, 'options' => $options], fn ($v) => $v !== null);
    }

    protected function newOrganization(string $name, int $userId)
    {
        Event::dispatch('contacts.organization.create.before');
        $org = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => $name, 'user_id' => $userId]);
        Event::dispatch('contacts.organization.create.after', $org);
        app(AttributionService::class)->touch($org->id, 'manual', 'manual:'.$org->id, 'lead.created');
        $statuses = app(LeadStatusRepository::class);
        $statuses->assign([$org->id], $statuses->ordered()->first()?->id);

        return $org;
    }

    protected function newPerson($org, string $name, ?string $email, ?string $phone, ?string $title, int $userId)
    {
        Event::dispatch('contacts.person.create.before');
        $person = app(PersonRepository::class)->create([
            'entity_type' => 'persons', 'name' => $name, 'job_title' => $title,
            'emails' => $email ? [['value' => $email, 'label' => 'work']] : [],
            'contact_numbers' => $phone ? [['value' => $phone, 'label' => 'work']] : [],
            'organization_id' => $org->id, 'user_id' => $userId,
        ]);
        Event::dispatch('contacts.person.create.after', $person);

        return $person;
    }

    protected function newDeal(int $personId, string $title, float $value, ?string $close, int $userId)
    {
        $pipelines = app(PipelineRepository::class);
        $pipeline = $pipelines->getDefaultPipeline() ?? $pipelines->getModel()->newQuery()->first();
        $stage = $pipeline?->stages()->orderBy('sort_order')->first();
        $source = app(SourceRepository::class)->getModel()->newQuery()->first();
        $type = app(TypeRepository::class)->getModel()->newQuery()->first();
        if (! $pipeline || ! $stage || ! $source || ! $type) {
            return null;
        }
        Event::dispatch('lead.create.before');
        $deal = app(LeadRepository::class)->create([
            'entity_type' => 'leads', 'title' => $title, 'lead_value' => $value, 'expected_close_date' => $close,
            'person_id' => $personId, 'user_id' => $userId, 'lead_pipeline_id' => $pipeline->id,
            'lead_pipeline_stage_id' => $stage->id, 'lead_source_id' => $source->id, 'lead_type_id' => $type->id,
        ]);
        Event::dispatch('lead.create.after', $deal);

        return $deal;
    }

    protected function activity(string $type, string $title, ?string $comment, ?Carbon $when, bool $done, ?Organization $lead, ?int $personId, int $userId)
    {
        Event::dispatch('activity.create.before');
        $activity = app(ActivityRepository::class)->create([
            'type' => $type, 'title' => $title, 'comment' => $comment,
            'schedule_from' => $type === 'note' ? null : ($when ?? now()),
            'schedule_to' => $type === 'note' ? null : ($when ?? now())->copy()->addMinutes(30),
            'is_done' => $done ? 1 : 0, 'user_id' => $userId,
        ]);
        if ($personId) {
            $activity->persons()->attach($personId);
        }
        if ($lead) {
            DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $lead->id, 'activity_id' => $activity->id]);
        }
        Event::dispatch('activity.create.after', $activity);

        return $activity;
    }

    /** Open and closed deals of a lead's people, newest first. */
    /** Open tasks, calls and meetings: the person's own, or every open one on a lead. */
    public function openTasks($user, ?Organization $lead, int $include = 0)
    {
        $named = $include ? DB::table('activities as a')->whereIn('a.type', ['call', 'meeting', TaskBoard::TYPE])->where('a.is_done', 0)->where('a.id', $include)
            ->when(! $lead, fn ($q) => $q->where('a.user_id', $user?->id ?? auth()->guard('user')->id()))->get(['a.id', 'a.title', 'a.type', 'a.schedule_from']) : collect();

        return $named->merge(DB::table('activities as a')
            ->whereIn('a.type', ['call', 'meeting', TaskBoard::TYPE])->where('a.is_done', 0)
            ->when($lead, fn ($q) => $q->whereIn('a.id', DB::table('workspace_organization_activities')->where('organization_id', $lead->id)->select('activity_id')))
            ->when(! $lead, fn ($q) => $q->where('a.user_id', $user?->id ?? auth()->guard('user')->id()))
            ->where('a.id', '!=', $include)
            ->orderByRaw('a.schedule_from IS NULL, a.schedule_from')->limit(25)->get(['a.id', 'a.title', 'a.type', 'a.schedule_from']))->values();
    }

    public function deals(Organization $lead)
    {
        return DB::table('leads')->whereIn('person_id', $lead->persons()->select('persons.id'))->orderByDesc('id')->limit(20)
            ->get(['id', 'title', 'lead_value', 'expected_close_date', 'lead_pipeline_id', 'lead_pipeline_stage_id']);
    }

    protected function personIn(Organization $lead, string $text)
    {
        $lower = Str::lower($text);

        return $lead->persons->sortByDesc(fn ($p) => mb_strlen($p->name))
            ->first(fn ($p) => Str::contains($lower, Str::lower($p->name)) || Str::contains($lower, Str::lower(Str::before($p->name, ' ').' ')));
    }

    protected function statusId(string $name): ?int
    {
        return $name === '' ? null : DB::table('workspace_lead_statuses')->whereRaw('LOWER(name) = ?', [Str::lower($name)])->value('id');
    }

    protected function stageId(object $deal, string $name): ?int
    {
        return $name === '' ? null : DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $deal->lead_pipeline_id)
            ->where(fn ($q) => $q->whereRaw('LOWER(name) = ?', [Str::lower($name)])->orWhereRaw('LOWER(code) = ?', [Str::lower($name)]))->value('id');
    }

    /** A new email or phone first, the old ones kept after it. */
    protected function putFirst(array $list, string $value): array
    {
        $rest = collect($list)->filter(fn ($e) => is_array($e) && Str::lower($e['value'] ?? '') !== Str::lower($value))->values()->all();

        return array_merge([['value' => $value, 'label' => 'work']], $rest);
    }

    protected function number(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $n = (float) preg_replace('/[^\d.]/', '', $value);
        if (preg_match('/\d\s*k\b/i', $value)) {
            $n *= 1000;
        } elseif (preg_match('/\d\s*(m|mm|million)\b/i', $value)) {
            $n *= 1000000;
        }

        return $n > 0 ? (string) $n : '';
    }

    protected function date(string $value): string
    {
        if ($value === '') {
            return '';
        }
        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return Agent::dueIn($value) ?? '';
        }
    }

    /** What's left once the command and the lead's name are taken off: "log a call with Acme: wants pricing" → "wants pricing". */
    protected function stripCommand(string $text, ?string $lead = null): string
    {
        $rest = preg_replace('/^(please\s+)?(add|log|create|make|record)\s+(a\s+)?(new\s+)?(note|call)\s*(to|on|for|with|about)?\s*/i', '', trim($text));
        if ($lead) {
            $rest = preg_replace('/^(the\s+)?'.preg_quote($lead, '/').'\s*/i', '', $rest);
        }
        $rest = trim($rest, " ,;:.-\t\n");

        return $rest === '' ? '' : Str::ucfirst($rest);
    }

    /** Stage names from a list or text (one per line, or separated by commas or arrows). */
    protected function stageList(mixed $stages): array
    {
        $items = is_array($stages) ? $stages : preg_split('/\r?\n|,|→|->|;/u', (string) $stages);

        return collect($items)->map(fn ($x) => mb_substr(trim(preg_replace('/^\s*(\d+[.)]|[-*•])\s*/u', '', is_scalar($x) ? (string) $x : '')), 0, 60))
            ->filter()->reject(fn ($x) => in_array(Str::lower($x), ['won', 'lost'], true))->unique()->take(15)->values()->all();
    }
}
