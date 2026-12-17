<?php

namespace Webkul\Workspace\Mcp\Tools;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Workspace\Http\Controllers\PipelineController;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Internal;
use Webkul\Workspace\Mcp\S;
use Webkul\Workspace\Mcp\Snapshot;
use Webkul\Workspace\Mcp\Tool;
use Webkul\Workspace\Mcp\Toolkit;
use Webkul\Workspace\Mcp\Undo;

/** Opportunities (Krayin leads/deals) and pipelines. */
class Deals extends Toolkit
{
    public function tools(): array
    {
        $id = S::id('Opportunity id.');
        $fields = [
            'title' => S::string('Opportunity title.', 255, 1),
            'value' => S::number('Deal value.', 0),
            'source' => S::string('Opportunity source name (get_crm_schema → opportunity_sources). Unknown names are created.', 100),
            'type' => S::string('Opportunity type name (get_crm_schema → opportunity_types).', 100),
            'expected_close_date' => S::date('Expected close date'),
            'description' => S::text('Description.', 20000),
            'owner_id' => S::id('Owner user id (list_team_members).'),
            'contact_id' => S::id('Primary contact id.'),
            'custom_fields' => S::fields('Custom field codes and values (get_crm_schema → custom_fields.opportunity).'),
        ] + $this->tagArgs();
        $stageArgs = [
            'pipeline_id' => S::id('Pipeline id (default pipeline if omitted).'),
            'stage_id' => S::id('Stage id.'),
            'stage' => S::string('Stage by name or code ("won", "lost"), instead of stage_id.', 100),
        ];
        $stageDef = S::object('One stage.', [
            'id' => S::id('Existing stage id (omit for a new stage).'),
            'name' => S::string('Stage name.', 100, 1),
            'type' => S::enum('open, won or lost. Exactly one won and one lost stage.', ['open', 'won', 'lost']),
            'probability' => S::integer('Win probability 0-100 (open stages).', 0, 100),
        ], ['name', 'type']);

        return [
            Tool::make('list_pipelines', 'All pipelines with their stages in order, stage types, probabilities and open deal count and value per stage.')
                ->group('Opportunities')->read()->args([])
                ->handle(fn () => $this->pipelines()),

            Tool::make('search_opportunities', 'Search and filter opportunities by text, pipeline, stage, status, owner, contact, company, tag, source, value, close date or staleness, with paging and sorting.')
                ->group('Opportunities')->read()->args([
                    'query' => S::string('Title, contact or company contains.', 200),
                    'status' => S::enum('open, won or lost.', ['open', 'won', 'lost']),
                    'pipeline_id' => S::id('Pipeline id.'),
                    'stage_id' => S::id('Stage id.'),
                    'stage' => S::string('Stage name.', 100),
                    'owner_id' => S::id('Owner user id.'),
                    'contact_id' => S::id('Contact id.'),
                    'company_id' => S::id('Company id.'),
                    'tag' => S::string('Has this tag.', 60),
                    'source' => S::string('Source name.', 100),
                    'min_value' => S::number('Value at least.', 0),
                    'max_value' => S::number('Value at most.', 0),
                    'close_after' => S::date('Expected close on or after'),
                    'close_before' => S::date('Expected close on or before'),
                    'closed_after' => S::date('Won/lost on or after'),
                    'stale_days' => S::integer('Not updated in at least this many days.', 1, 3650),
                ] + S::paging(['title', 'value', 'expected_close_date', 'created_at', 'updated_at', 'closed_at']))
                ->handle(fn (array $a) => $this->search($a)),

            Tool::make('get_opportunity', 'One opportunity with contact, company, stage history, activity timeline, revenue profile and custom fields.')
                ->group('Opportunities')->read()->args(['opportunity_id' => $id], ['opportunity_id'])
                ->handle(fn (array $a) => $this->show((int) $a['opportunity_id'])),

            Tool::make('create_opportunity', 'Create an opportunity for a contact (contact_id, or company_id to use its first contact, or a new contact). If the contact already has an open opportunity with the same title it is returned instead (duplicate: true).')
                ->group('Opportunities')->write()->args($fields + $stageArgs + [
                    'company_id' => S::id('Company id; its first contact is used when contact_id is not given.'),
                    'contact' => S::object('Create a new contact for this opportunity.', ['name' => S::string('Full name.', 255, 1), 'email' => S::email('Email.'), 'phone' => S::string('Phone.', 50)], ['name']),
                ], ['title'])
                ->handle(fn (array $a, Context $c) => $this->create($a, $c)),

            Tool::make('update_opportunity', 'Update an opportunity: title, value, source, type, close date, description, owner, contact, tags, custom fields, and optionally its stage. Returns previous and new values.')
                ->group('Opportunities')->write()->args(['opportunity_id' => $id] + $fields + $stageArgs + ['lost_reason' => S::string('Reason, when moving to lost.', 500)], ['opportunity_id'])
                ->handle(fn (array $a, Context $c) => $this->update($a, $c)),

            Tool::make('move_opportunity', 'Move an opportunity to another stage (by stage name, code or id), optionally into another pipeline. Use "won" or "lost" to close it.')
                ->group('Opportunities')->write()->args(['opportunity_id' => $id, 'stage' => S::string('Stage name, code or id.', 100, 1), 'pipeline_id' => S::id('Move into this pipeline.'), 'reason' => S::string('Why (kept in stage history; used as lost reason).', 500)], ['opportunity_id', 'stage'])
                ->handle(fn (array $a, Context $c) => $this->update(['opportunity_id' => $a['opportunity_id'], 'stage' => $a['stage'], 'pipeline_id' => $a['pipeline_id'] ?? null, 'lost_reason' => $a['reason'] ?? null, 'reason' => $a['reason'] ?? null], $c)),

            Tool::make('mark_opportunity_won', 'Close an opportunity as won (moves it to its pipeline\'s won stage; the company becomes a customer). Optionally set the final value.')
                ->group('Opportunities')->write()->args(['opportunity_id' => $id, 'value' => S::number('Final deal value.', 0), 'note' => S::string('Short note kept in stage history.', 500)], ['opportunity_id'])
                ->handle(fn (array $a, Context $c) => $this->update(['opportunity_id' => $a['opportunity_id'], 'stage' => 'won', 'reason' => $a['note'] ?? null] + (isset($a['value']) ? ['value' => $a['value']] : []), $c)),

            Tool::make('mark_opportunity_lost', 'Close an opportunity as lost with a reason.')
                ->group('Opportunities')->write()->args(['opportunity_id' => $id, 'lost_reason' => S::string('Why it was lost.', 500, 1)], ['opportunity_id', 'lost_reason'])
                ->handle(fn (array $a, Context $c) => $this->update(['opportunity_id' => $a['opportunity_id'], 'stage' => 'lost', 'lost_reason' => $a['lost_reason'], 'reason' => $a['lost_reason']], $c)),

            Tool::make('delete_opportunity', 'Delete an opportunity with its stage history and activity links. Asks for confirmation; undo_ai_change restores it.')
                ->group('Opportunities')->manage()->destructive()->args(['opportunity_id' => $id], ['opportunity_id'])
                ->confirmAlways(fn (array $a) => ['delete_opportunity' => $this->presentDeal($this->deal((int) $a['opportunity_id'])), 'recoverable' => 'Yes, with undo_ai_change.'])
                ->handle(fn (array $a, Context $c) => $this->delete((int) $a['opportunity_id'], $c)),

            Tool::make('create_pipeline', 'Create a sales pipeline. Give stages in order: at least one open stage, exactly one won and one lost stage.')
                ->group('Pipelines')->manage()->permission('workspace.settings')->args([
                    'name' => S::string('Pipeline name.', 100, 1),
                    'stages' => S::arrayOf('Stages in order.', $stageDef, 50, 3),
                    'rotten_days' => S::integer('Days without activity before a deal is flagged (default 30).', 0, 3650),
                ], ['name', 'stages'])
                ->handle(fn (array $a, Context $c) => $this->savePipeline(null, $a, $c)),

            Tool::make('update_pipeline', 'Rename a pipeline or change its stages. Send the full stage list in order: include existing stage ids to keep them (rename/reorder/probability), omit ids for new stages. Stages that hold deals or history cannot be removed and existing stage types cannot change.')
                ->group('Pipelines')->manage()->permission('workspace.settings')->args([
                    'pipeline_id' => S::id('Pipeline id.'),
                    'name' => S::string('New name.', 100, 1),
                    'stages' => S::arrayOf('Full stage list in order.', $stageDef, 50, 3),
                    'rotten_days' => S::integer('Days without activity before a deal is flagged.', 0, 3650),
                ], ['pipeline_id'])
                ->handle(fn (array $a, Context $c) => $this->savePipeline((int) $a['pipeline_id'], $a, $c)),
        ];
    }

    protected function pipelines(): array
    {
        $counts = $this->deals()->select('lead_pipeline_stage_id', DB::raw('COUNT(*) as deals'), DB::raw('COALESCE(SUM(lead_value),0) as value'))->groupBy('lead_pipeline_stage_id')->get()->keyBy('lead_pipeline_stage_id');

        return ['pipelines' => app(PipelineRepository::class)->getModel()->newQuery()->with(['stages' => fn ($q) => $q->orderBy('sort_order')])->orderByDesc('is_default')->orderBy('name')->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'is_default' => (bool) $p->is_default, 'rotten_days' => $p->rotten_days,
                'stages' => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'code' => $s->code, 'type' => in_array($s->code, ['won', 'lost']) ? $s->code : 'open', 'probability' => $s->probability, 'deals' => (int) ($counts[$s->id]->deals ?? 0), 'value' => (float) ($counts[$s->id]->value ?? 0)])->all()])->all()];
    }

    protected function search(array $a): array
    {
        $query = $this->deals()->with(['stage', 'pipeline', 'person.organization', 'user', 'source', 'tags'])->select('leads.*');
        if (! empty($a['query'])) {
            $like = $this->like($a['query']);
            $query->where(fn ($q) => $q->where('leads.title', 'like', $like)->orWhereIn('leads.person_id', DB::table('persons')->leftJoin('organizations', 'organizations.id', '=', 'persons.organization_id')->select('persons.id')->where('persons.name', 'like', $like)->orWhere('organizations.name', 'like', $like)));
        }
        if (! empty($a['status'])) {
            $query->whereIn('leads.lead_pipeline_stage_id', DB::table('lead_pipeline_stages')->select('id')->when($a['status'] === 'open', fn ($q) => $q->whereNotIn('code', ['won', 'lost']), fn ($q) => $q->where('code', $a['status'])));
        }
        $query->when(! empty($a['pipeline_id']), fn ($q) => $q->where('leads.lead_pipeline_id', $a['pipeline_id']))
            ->when(! empty($a['stage_id']), fn ($q) => $q->where('leads.lead_pipeline_stage_id', $a['stage_id']))
            ->when(! empty($a['stage']), fn ($q) => $q->whereIn('leads.lead_pipeline_stage_id', DB::table('lead_pipeline_stages')->select('id')->where('name', $a['stage'])->orWhere('code', $a['stage'])))
            ->when(! empty($a['owner_id']), fn ($q) => $q->where('leads.user_id', $a['owner_id']))
            ->when(! empty($a['contact_id']), fn ($q) => $q->where('leads.person_id', $a['contact_id']))
            ->when(! empty($a['company_id']), fn ($q) => $q->whereIn('leads.person_id', DB::table('persons')->select('id')->where('organization_id', $a['company_id'])))
            ->when(! empty($a['tag']), fn ($q) => $q->whereIn('leads.id', DB::table('lead_tags')->join('tags', 'tags.id', '=', 'lead_tags.tag_id')->select('lead_id')->where('tags.name', $a['tag'])))
            ->when(! empty($a['source']), fn ($q) => $q->whereIn('leads.lead_source_id', DB::table('lead_sources')->select('id')->where('name', $a['source'])))
            ->when(isset($a['min_value']), fn ($q) => $q->where('leads.lead_value', '>=', $a['min_value']))
            ->when(isset($a['max_value']), fn ($q) => $q->where('leads.lead_value', '<=', $a['max_value']))
            ->when(! empty($a['close_after']), fn ($q) => $q->where('leads.expected_close_date', '>=', $a['close_after']))
            ->when(! empty($a['close_before']), fn ($q) => $q->where('leads.expected_close_date', '<=', $a['close_before']))
            ->when(! empty($a['closed_after']), fn ($q) => $q->where('leads.closed_at', '>=', Carbon::parse($a['closed_after'])->startOfDay()))
            ->when(! empty($a['stale_days']), fn ($q) => $q->where('leads.updated_at', '<', now()->subDays($a['stale_days'])));
        $result = $this->paginate($query, $a, ['title' => 'leads.title', 'value' => 'leads.lead_value', 'expected_close_date' => 'leads.expected_close_date', 'created_at' => 'leads.created_at', 'updated_at' => 'leads.updated_at', 'closed_at' => 'leads.closed_at'], fn ($d) => $this->presentDeal($d));
        $result['total_value'] = (float) (clone $query)->reorder()->sum('leads.lead_value');

        return $result;
    }

    public function show(int $id): array
    {
        $lead = $this->deal($id);
        $activityIds = DB::table('lead_activities')->where('lead_id', $id)->pluck('activity_id');
        $profile = DB::table('workspace_opportunity_profiles')->where('lead_id', $id)->first();

        return $this->presentDeal($lead, true) + [
            'probability' => $lead->stage?->probability,
            'contact_details' => $lead->person ? $this->presentContact($lead->person) : null,
            'revenue' => $profile ? collect((array) $profile)->only(['mrr', 'implementation_fee', 'pilot_fee', 'annual_contract_value', 'total_contract_value', 'currency', 'contract_months', 'probability'])->all() : null,
            'stage_history' => DB::table('workspace_stage_history as h')->leftJoin('lead_pipeline_stages as f', 'f.id', '=', 'h.previous_stage_id')->leftJoin('lead_pipeline_stages as t', 't.id', '=', 'h.new_stage_id')->leftJoin('users as u', 'u.id', '=', 'h.user_id')
                ->where('h.lead_id', $id)->orderByDesc('h.id')->limit(50)->get(['f.name as from', 't.name as to', 'u.name as by', 'h.actor', 'h.reason', 'h.entered_at'])
                ->map(fn ($h) => ['from' => $h->from, 'to' => $h->to, 'by' => $h->by ?? $h->actor, 'reason' => $h->reason, 'at' => $this->date($h->entered_at)])->all(),
            'timeline' => ActivityProxy::modelClass()::query()->with('user')->whereIn('id', $activityIds->all() ?: [0])->orderByDesc('created_at')->limit(50)->get()->map(fn ($a) => $this->presentActivity($a))->all(),
        ];
    }

    /** Resolves a stage of the given pipeline by id, name or code. */
    protected function stage(int $pipelineId, mixed $wanted)
    {
        $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipelineId)->orderBy('sort_order')->get();
        $wanted = trim((string) $wanted);
        $stage = $stages->first(fn ($s) => (string) $s->id === $wanted || strcasecmp($s->name, $wanted) === 0 || strcasecmp((string) $s->code, $wanted) === 0);
        abort_unless($stage, 422, 'Unknown stage "'.$wanted.'". Stages in this pipeline: '.$stages->pluck('name')->implode(', ').'.');

        return $stage;
    }

    protected function pipelineId(?int $id): int
    {
        if ($id) {
            abort_unless(DB::table('lead_pipelines')->where('id', $id)->exists(), 422, 'Unknown pipeline_id. Call list_pipelines.');

            return $id;
        }

        return (int) (DB::table('lead_pipelines')->where('is_default', 1)->value('id') ?? DB::table('lead_pipelines')->orderBy('id')->value('id'));
    }

    protected function sourceId(?string $name): ?int
    {
        if (! $name) {
            return null;
        }

        return DB::table('lead_sources')->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->value('id')
            ?? DB::table('lead_sources')->insertGetId(['name' => trim($name), 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function typeId(?string $name): ?int
    {
        if (! $name) {
            return null;
        }
        $id = DB::table('lead_types')->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->value('id');
        abort_unless($id, 422, 'Unknown type "'.$name.'". Options: '.DB::table('lead_types')->pluck('name')->implode(', ').'.');

        return $id;
    }

    public function create(array $a, Context $c, bool $standalone = true): array
    {
        $undo = [];
        $owner = $this->assignee($a['owner_id'] ?? null) ?? $c->user->id;
        if (! empty($a['contact_id'])) {
            $personId = $this->contact((int) $a['contact_id'])->id;
        } elseif (! empty($a['contact'])) {
            $contact = app(Contacts::class)->create($a['contact'] + (! empty($a['company_id']) ? ['company_id' => $a['company_id']] : []) + ['owner_id' => $owner], $c, false);
            $personId = $contact['id'];
            if (empty($contact['duplicate'])) {
                $undo[] = Undo::created('persons', $personId, 'contact');
            }
            abort_if(! empty($contact['duplicate']) && $contact['name'] === null, 403, $contact['message']);
        } elseif (! empty($a['company_id'])) {
            $company = $this->company((int) $a['company_id']);
            $personId = DB::table('persons')->where('organization_id', $company->id)->orderBy('id')->value('id');
            abort_unless($personId, 422, "{$company->name} has no contacts. Pass contact: {name, email} to create one.");
        } else {
            abort(422, 'Give contact_id, company_id or contact {name, email} for the opportunity.');
        }

        $existing = $this->deals()->where('person_id', $personId)->whereRaw('LOWER(title) = ?', [mb_strtolower(trim($a['title']))])
            ->whereNotIn('lead_pipeline_stage_id', DB::table('lead_pipeline_stages')->select('id')->whereIn('code', ['won', 'lost']))->first();
        if ($existing) {
            return ['ok' => true, 'action' => 'none', 'duplicate' => true, 'entity' => 'opportunity', 'id' => $existing->id, 'title' => $existing->title, 'message' => 'This contact already has an open opportunity with this title; nothing was created.', 'url' => route('admin.leads.view', $existing->id), 'changes' => (object) []];
        }

        $pipelineId = $this->pipelineId($a['pipeline_id'] ?? null);
        $stage = ! empty($a['stage_id']) || ! empty($a['stage']) ? $this->stage($pipelineId, $a['stage_id'] ?? $a['stage']) : DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipelineId)->orderBy('sort_order')->first();
        Event::dispatch('lead.create.before');
        $lead = app(LeadRepository::class)->create([
            'entity_type' => 'leads', 'title' => trim($a['title']), 'description' => $a['description'] ?? null, 'lead_value' => $a['value'] ?? 0,
            'expected_close_date' => $a['expected_close_date'] ?? null, 'person_id' => $personId, 'user_id' => $owner,
            'lead_pipeline_id' => $pipelineId, 'lead_pipeline_stage_id' => $stage->id,
            'lead_source_id' => $this->sourceId($a['source'] ?? null) ?? DB::table('lead_sources')->value('id'),
            'lead_type_id' => $this->typeId($a['type'] ?? null) ?? DB::table('lead_types')->value('id'),
        ]);
        Event::dispatch('lead.create.after', $lead);
        if (in_array($stage->code, ['won', 'lost'])) {
            DB::table('leads')->where('id', $lead->id)->update(['closed_at' => now()]);
        }
        $tags = $this->touchesTags($a) ? $this->applyTags('deal', $lead->id, $a['tags'] ?? null, $a['add_tags'] ?? []) : [];
        $this->saveCustom('leads', $lead->id, $a['custom_fields'] ?? []);
        if ($standalone) {
            $undo[] = Undo::created('leads', $lead->id, 'opportunity');
            $c->undo(Undo::combine(...$undo));
        }

        return ['ok' => true, 'action' => 'created', 'entity' => 'opportunity', 'id' => $lead->id, 'title' => $lead->title, 'contact_id' => $personId, 'pipeline_id' => $pipelineId, 'stage' => $stage->name, 'value' => (float) $lead->lead_value, 'tags' => $tags,
            'url' => route('admin.leads.view', $lead->id), 'changes' => ['opportunity' => ['from' => null, 'to' => $lead->title]]];
    }

    public function update(array $a, Context $c): array
    {
        $lead = $this->deal((int) $a['opportunity_id']);
        $id = $lead->id;
        $before = $this->presentDeal($lead, true);
        $undo = Undo::capture(['leads' => ['id' => $id]], ['attribute_values' => ['entity_type' => 'leads', 'entity_id' => $id], 'lead_tags' => ['lead_id' => $id]]);

        $values = [];
        foreach (['title' => 'title', 'value' => 'lead_value', 'description' => 'description', 'expected_close_date' => 'expected_close_date'] as $arg => $column) {
            if (array_key_exists($arg, $a) && $a[$arg] !== null) {
                $values[$column] = is_string($a[$arg]) ? trim($a[$arg]) : $a[$arg];
            }
        }
        if (! empty($a['source'])) {
            $values['lead_source_id'] = $this->sourceId($a['source']);
        }
        if (! empty($a['type'])) {
            $values['lead_type_id'] = $this->typeId($a['type']);
        }
        if (! empty($a['owner_id'])) {
            $values['user_id'] = $this->assignee($a['owner_id']);
        }
        if (! empty($a['contact_id'])) {
            $values['person_id'] = $this->contact((int) $a['contact_id'])->id;
        }
        $stage = null;
        if (! empty($a['stage_id']) || ! empty($a['stage'])) {
            $pipelineId = ! empty($a['pipeline_id']) ? $this->pipelineId((int) $a['pipeline_id']) : $lead->lead_pipeline_id;
            $stage = $this->stage($pipelineId, $a['stage_id'] ?? $a['stage']);
            if ($stage->id !== $lead->lead_pipeline_stage_id) {
                $values['lead_pipeline_id'] = $pipelineId;
                $values['lead_pipeline_stage_id'] = $stage->id;
            }
            if ($stage->code === 'lost' && ! empty($a['lost_reason'])) {
                $values['lost_reason'] = mb_substr($a['lost_reason'], 0, 500);
            }
        } elseif (! empty($a['pipeline_id']) && (int) $a['pipeline_id'] !== $lead->lead_pipeline_id) {
            $pipelineId = $this->pipelineId((int) $a['pipeline_id']);
            $values['lead_pipeline_id'] = $pipelineId;
            $values['lead_pipeline_stage_id'] = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipelineId)->orderBy('sort_order')->value('id');
        }

        if ($values) {
            Event::dispatch('lead.update.before', $id);
            $updated = app(LeadRepository::class)->update($values + ['entity_type' => 'leads'], $id, array_keys($values));
            Event::dispatch('lead.update.after', $updated);
            if (isset($values['lead_pipeline_stage_id'])) {
                rescue(fn () => DB::table('workspace_stage_history')->where('lead_id', $id)->where('new_stage_id', $values['lead_pipeline_stage_id'])->latest('id')->limit(1)->update(['actor' => 'ai', 'reason' => isset($a['reason']) ? mb_substr($a['reason'], 0, 255) : 'Changed by AI assistant']), report: false);
            }
        }
        if ($this->touchesTags($a)) {
            $this->applyTags('deal', $id, $a['tags'] ?? null, $a['add_tags'] ?? [], $a['remove_tags'] ?? []);
        }
        $custom = $this->saveCustom('leads', $id, $a['custom_fields'] ?? []);

        $after = $this->presentDeal($this->deal($id), true);
        $changes = $this->diff(collect($before)->except(['updated_at', 'custom_fields', 'url'])->all(), collect($after)->except(['updated_at', 'custom_fields', 'url'])->all());
        foreach ($custom as $code => $change) {
            $changes['custom_fields.'.$code] = $change;
        }
        $c->undo($undo);

        return $this->changed('opportunity', $id, $changes ? 'updated' : 'unchanged', $changes, ['title' => $after['title'], 'stage' => $after['stage'], 'status' => $after['status'], 'url' => $after['url']]
            + ($stage && $stage->code === 'won' ? ['next' => 'The company is now a customer. Consider create_task for onboarding.'] : []));
    }

    protected function delete(int $id, Context $c): array
    {
        $lead = $this->deal($id);
        $snapshot = Snapshot::deal($id);
        Event::dispatch('lead.delete.before', $id);
        app(LeadRepository::class)->delete($id);
        Event::dispatch('lead.delete.after', $id);
        $c->undo(['steps' => [['op' => 'snapshot', 'snapshot' => $snapshot]]]);

        return $this->changed('opportunity', $id, 'deleted', ['opportunity' => ['from' => $lead->title, 'to' => null]], ['value' => (float) $lead->lead_value]);
    }

    protected function savePipeline(?int $id, array $a, Context $c): array
    {
        $current = $id ? app(PipelineRepository::class)->getModel()->newQuery()->with(['stages' => fn ($q) => $q->orderBy('sort_order')])->findOrFail($id) : null;
        $present = fn ($p) => ['name' => $p->name, 'rotten_days' => $p->rotten_days, 'stages' => $p->stages->map(fn ($s) => $s->name.' ('.(in_array($s->code, ['won', 'lost']) ? $s->code : 'open').', '.$s->probability.'%)')->all()];
        $stages = $a['stages'] ?? $current?->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'type' => in_array($s->code, ['won', 'lost']) ? $s->code : 'open', 'probability' => $s->probability])->all();
        $input = [
            'name' => $a['name'] ?? $current?->name,
            'rotten_days' => $a['rotten_days'] ?? $current?->rotten_days ?? 30,
            'stages' => collect($stages)->map(fn ($s) => ['id' => $s['id'] ?? null, 'name' => $s['name'], 'type' => $s['type'], 'probability' => $s['probability'] ?? ($s['type'] === 'won' ? 100 : ($s['type'] === 'lost' ? 0 : 20))])->all(),
        ];
        $undo = $current ? Undo::capture(['lead_pipelines' => ['id' => $id], 'lead_pipeline_stages' => ['lead_pipeline_id' => $id]]) : null;
        $existingStageIds = $current ? $current->stages->pluck('id')->all() : [];

        Internal::call(PipelineController::class, 'save', $input, ['id' => $id]);

        $pipeline = $id ? app(PipelineRepository::class)->getModel()->newQuery()->with(['stages' => fn ($q) => $q->orderBy('sort_order')])->findOrFail($id)
            : app(PipelineRepository::class)->getModel()->newQuery()->with(['stages' => fn ($q) => $q->orderBy('sort_order')])->where('name', $input['name'])->firstOrFail();
        if ($undo) {
            $new = $pipeline->stages->pluck('id')->diff($existingStageIds);
            $c->undo(['steps' => array_merge($new->map(fn ($sid) => ['op' => 'delete', 'table' => 'lead_pipeline_stages', 'where' => ['id' => $sid]])->values()->all(), $undo['steps'])]);
        }

        return $this->changed('pipeline', $pipeline->id, $id ? 'updated' : 'created', $id ? $this->diff($present($current), $present($pipeline)) : ['pipeline' => ['from' => null, 'to' => $present($pipeline)]],
            ['name' => $pipeline->name, 'stages' => $pipeline->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'type' => in_array($s->code, ['won', 'lost']) ? $s->code : 'open', 'probability' => $s->probability])->all(), 'url' => route('admin.workspace.opportunities.index', ['pipeline' => $pipeline->id])]);
    }
}
