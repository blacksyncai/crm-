<?php

namespace Webkul\Workspace\Mcp\Tools;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\S;
use Webkul\Workspace\Mcp\Tool;
use Webkul\Workspace\Mcp\Toolkit;
use Webkul\Workspace\Mcp\Undo;

/** Discovery, team, audit and undo tools. */
class Workspace extends Toolkit
{
    public function tools(): array
    {
        return [
            Tool::make('get_crm_schema', 'Describe this CRM: pipelines with stage ids, deal sources, company sources, company statuses, lifecycles, tags in use and custom fields per record type. Call before creating or filtering when you need ids or codes.')
                ->group('Workspace')->read()->handle(fn () => $this->schema()),

            Tool::make('list_team_members', 'Active team members you can see and assign records to, with their user ids and roles.')
                ->group('Workspace')->read()->args(['query' => S::string('Filter by name or email.', 100)])
                ->handle(fn (array $a) => ['data' => $this->teammates()->with('role')->when(! empty($a['query']), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $this->like($a['query']))->orWhere('email', 'like', $this->like($a['query']))))->orderBy('name')->limit(200)->get()
                    ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role?->name, 'is_you' => $u->id === $this->user()->id])->all()]),

            Tool::make('whoami', 'The signed-in CRM user, their role, data scope and what this AI connection may do.')
                ->group('Workspace')->read()->handle(fn (array $a, Context $c) => ['user' => ['id' => $c->user->id, 'name' => $c->user->name, 'email' => $c->user->email, 'role' => $c->user->role?->name], 'data_scope' => $this->userIds() === null ? 'all records' : 'records owned by '.count($this->userIds()).' user(s)', 'access' => $c->scopes, 'crm_url' => url('/')]),

            Tool::make('list_ai_activity', 'Recent changes and calls made through AI connectors by you, newest first, with audit ids usable by undo_ai_change.')
                ->group('Workspace')->read()->args(['status' => S::enum('Filter by outcome.', ['ok', 'error', 'confirmation_required', 'denied', 'undone']), 'changes_only' => S::boolean('Only calls that changed data.'), 'tool' => S::string('Only this tool.', 80), 'page' => S::integer('Page, from 1.', 1, 1000), 'per_page' => S::integer('Rows per page (max 100).', 1, 100)])
                ->handle(fn (array $a) => $this->activity($a)),

            Tool::make('undo_ai_change', 'Reverse a change made through an AI connector (update, create, delete, merge, stage move, tags...). Shows what will be restored and asks for confirmation first.')
                ->group('Workspace')->write()->destructive()->args(['audit_id' => S::id('audit_id returned by the change, or from list_ai_activity.')], ['audit_id'])
                ->confirmAlways(fn (array $a) => $this->undoPreview((int) $a['audit_id']))
                ->handle(fn (array $a) => $this->undo((int) $a['audit_id'])),
        ];
    }

    protected function schema(): array
    {
        $pipelines = DB::table('lead_pipelines')->orderByDesc('is_default')->orderBy('id')->get();
        $stages = DB::table('lead_pipeline_stages')->orderBy('sort_order')->get()->groupBy('lead_pipeline_id');
        $custom = fn (string $type) => $this->customAttributes($type)->map(fn ($a) => ['code' => $a->code, 'name' => $a->name, 'type' => $a->type, 'required' => (bool) $a->is_required, 'options' => DB::table('attribute_options')->where('attribute_id', $a->id)->pluck('name')->all() ?: null])->values()->all();

        return [
            'terms' => ['company' => 'An account/organization (older tools call it a lead).', 'contact' => 'A person, usually at a company.', 'opportunity' => 'A deal in a pipeline stage.'],
            'pipelines' => $pipelines->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'is_default' => (bool) $p->is_default, 'rotten_days' => $p->rotten_days, 'stages' => ($stages[$p->id] ?? collect())->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'type' => in_array($s->code, ['won', 'lost']) ? $s->code : 'open', 'probability' => $s->probability])->values()->all()])->all(),
            'opportunity_sources' => DB::table('lead_sources')->orderBy('name')->get(['id', 'name'])->all(),
            'opportunity_types' => DB::table('lead_types')->orderBy('name')->get(['id', 'name'])->all(),
            'company_sources' => DB::table('workspace_acquisition_sources')->where('active', 1)->orderBy('label')->get(['id', 'code', 'label as name'])->all(),
            'company_statuses' => DB::table('workspace_lead_statuses')->orderBy('sort_order')->get(['id', 'name'])->all(),
            'company_lifecycles' => ['prospect', 'qualified', 'customer', 'nurture', 'lost', 'trial', 'onboarding'],
            'company_tags_in_use' => DB::table('workspace_lead_labels')->select('label')->distinct()->orderBy('label')->limit(200)->pluck('label')->all(),
            'contact_and_opportunity_tags' => DB::table('tags')->orderBy('name')->limit(200)->pluck('name')->all(),
            'custom_fields' => ['company' => $custom('organizations'), 'contact' => $custom('persons'), 'opportunity' => $custom('leads')],
            'task_priorities' => ['low', 'normal', 'high', 'urgent'],
            'task_statuses' => ['todo', 'in_progress', 'review', 'done'],
            'task_boards' => app(Boards::class)->boards()['boards'],
            'ticket_statuses' => ['open', 'in_progress', 'waiting', 'resolved'],
        ];
    }

    protected function activity(array $a): array
    {
        $query = DB::table('workspace_mcp_calls')->where('user_id', $this->user()->id)
            ->when(! empty($a['status']), fn ($q) => $a['status'] === 'undone' ? $q->whereNotNull('undone_at') : $q->where('status', $a['status']))
            ->when(! empty($a['changes_only']), fn ($q) => $q->where('access', '!=', 'read')->where('status', 'ok'))
            ->when(! empty($a['tool']), fn ($q) => $q->where('tool', $a['tool']));
        $page = (int) ($a['page'] ?? 1);
        $per = (int) ($a['per_page'] ?? 25);
        $total = (clone $query)->count();

        return [
            'data' => $query->orderByDesc('id')->forPage($page, $per)->get()->map(fn ($row) => [
                'audit_id' => $row->id, 'tool' => $row->tool, 'status' => $row->status, 'access' => $row->access, 'at' => $this->date($row->created_at),
                'client' => $row->client_name, 'arguments' => json_decode($row->arguments ?? 'null', true), 'error' => $row->error,
                'changes' => $row->access !== 'read' ? (json_decode($row->result ?? 'null', true)['changes'] ?? null) : null,
                'undoable' => $row->undo !== null && $row->undone_at === null, 'undone_at' => $this->date($row->undone_at), 'duration_ms' => $row->duration_ms,
            ])->all(),
            'page' => $page, 'per_page' => $per, 'total' => $total, 'has_more' => $page * $per < $total,
        ];
    }

    protected function undoable(int $id)
    {
        $row = DB::table('workspace_mcp_calls')->where('id', $id)->where('user_id', $this->user()->id)->first();
        abort_unless($row, 404, "No AI change #{$id} of yours was found.");
        abort_if($row->tool === 'undo_ai_change', 422, 'An undo cannot itself be undone. Make the change again instead.');
        abort_if($row->undone_at, 409, "Change #{$id} was already undone.");
        abort_unless($row->status === 'ok' && $row->undo, 422, "Change #{$id} ({$row->tool}) cannot be undone automatically".($row->access === 'read' ? ': it changed nothing.' : '. Reverse it with the matching update tool.'));

        return $row;
    }

    protected function undoPreview(int $id): array
    {
        $row = $this->undoable($id);
        $undo = json_decode(Crypt::decryptString($row->undo), true);

        return ['audit_id' => $id, 'tool' => $row->tool, 'made_at' => $this->date($row->created_at), 'original_changes' => json_decode($row->result ?? 'null', true)['changes'] ?? null,
            'will' => collect($undo['steps'] ?? [])->map(fn ($s) => match ($s['op']) {
                'update' => 'restore '.$s['table'].' #'.$s['where']['id'].' to its earlier values',
                'replace' => 'reset '.$s['table'].' rows to their earlier state',
                'delete' => 'remove '.$s['table'].' #'.($s['where']['id'] ?? '?').' that the change created',
                'snapshot' => 'restore deleted records: '.implode(', ', array_map(fn ($t, $r) => count($r).' '.$t, array_keys($s['snapshot']['rows'] ?? []), $s['snapshot']['rows'] ?? [])),
                default => $s['op'],
            })->all(), 'note' => 'Later edits to the same fields are overwritten by the restore.'];
    }

    protected function undo(int $id): array
    {
        $row = $this->undoable($id);
        $done = Undo::apply(json_decode(Crypt::decryptString($row->undo), true));
        DB::table('workspace_mcp_calls')->where('id', $id)->update(['undone_at' => now(), 'updated_at' => now()]);

        return ['ok' => true, 'action' => 'undone', 'entity' => 'ai_change', 'id' => $id, 'tool' => $row->tool, 'restored' => $done, 'changes' => ['undone_at' => ['from' => null, 'to' => now()->toIso8601String()]]];
    }
}
