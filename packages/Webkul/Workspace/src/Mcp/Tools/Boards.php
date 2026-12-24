<?php

namespace Webkul\Workspace\Mcp\Tools;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Http\Controllers\TaskController;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Internal;
use Webkul\Workspace\Mcp\S;
use Webkul\Workspace\Mcp\Snapshot;
use Webkul\Workspace\Mcp\Tool;
use Webkul\Workspace\Mcp\Toolkit;
use Webkul\Workspace\Mcp\Undo;
use Webkul\Workspace\Models\TaskState;
use Webkul\Workspace\Platform\DriveSync;
use Webkul\Workspace\Platform\IntegrationHub;
use Webkul\Workspace\RealEstate\Wholesaling;
use Webkul\Workspace\Repositories\TaskPipelineRepository;
use Webkul\Workspace\Tenancy\Tenancy;

/** Task boards (Client work, Sales and follow-up, Admin work and custom ones) and read-only workspace setup: integrations, Google Drive syncs, lead routing. */
class Boards extends Toolkit
{
    public function tools(): array
    {
        $columns = S::arrayOf('Columns, left to right. Exactly one may be done:true (moving a task there finishes it); if none is, the last column is the done one. Keep a column\'s key to keep its tasks in it.', S::object('A column.', [
            'key' => S::string('Existing column key (from list_task_boards). Leave out for a new column.', 40),
            'name' => S::string('Column name.', 40, 1),
            'done' => S::boolean('This column means done.'),
        ], ['name']), 12, 2);

        return [
            Tool::make('list_task_boards', 'Task boards with their columns (key, name, which one means done) and open task counts. Every workspace starts with Client work, Sales and follow-up and Admin work; tasks on no board are on General (columns todo, in_progress, review, done). Use the ids and column keys with create_task, update_task and move_task.')
                ->group('Tasks')->read()->handle(fn () => $this->boards()),

            Tool::make('create_task_board', 'Create a task board with its own columns, e.g. "Hiring" with Applied, Interviewing, Offer, Hired.')
                ->group('Tasks')->write()->args(['name' => S::string('Board name.', 100, 1), 'columns' => $columns], ['name', 'columns'])
                ->handle(fn (array $a, Context $c) => $this->createBoard($a, $c)),

            Tool::make('update_task_board', 'Rename a task board and/or replace its columns (rename, add, reorder, remove, change which means done). Tasks in a removed column move to the first open column. Returns previous and new values.')
                ->group('Tasks')->write()->args(['board_id' => S::id('Board id.'), 'name' => S::string('New name.', 100, 1), 'columns' => $columns], ['board_id'])
                ->handle(fn (array $a, Context $c) => $this->updateBoard($a, $c)),

            Tool::make('delete_task_board', 'Delete a task board. Its tasks are kept and move to General. Asks for confirmation; undo_ai_change brings the board back.')
                ->group('Tasks')->manage()->destructive()->args(['board_id' => S::id('Board id.')], ['board_id'])
                ->confirmAlways(fn (array $a) => ['delete_task_board' => $this->board((int) $a['board_id'])])
                ->handle(fn (array $a, Context $c) => $this->deleteBoard((int) $a['board_id'], $c)),

            Tool::make('move_task', 'Move a task to another board and/or column. Moving into the board\'s done column finishes it and awards its points; moving out reopens it. board_id 0 means General.')
                ->group('Tasks')->write()->args([
                    'task_id' => S::id('Task id.'),
                    'board_id' => S::integer('Target board id (0 for General). Default: the task\'s current board.', 0),
                    'board' => S::string('Or the target board\'s name, e.g. "Admin work".', 100),
                    'column' => S::string('Column key on that board (from list_task_boards). Default: the board\'s first open column.', 40),
                ], ['task_id'])
                ->handle(fn (array $a, Context $c) => $this->moveTask($a, $c)),

            Tool::make('list_integrations', 'What is connected in this workspace (the Integrations hub): BlackSync AI calling, Gmail/Outlook, calendar, phone numbers, website forms, Google Drive and Sheets, other CRMs, Zapier, AI assistants, property data. Each with on/off, a plain status and a link to its settings. Wholesaling on/off is included.')
                ->group('Workspace')->read()->handle(fn (array $a, Context $c) => $this->integrations($c)),

            Tool::make('list_drive_syncs', 'Google Drive files synced into the CRM as leads and contacts: file, sheet tab, schedule, last sync, rows added/updated/skipped, status and last error. Read only; changing a sync is done in Settings, Google Drive.')
                ->group('Workspace')->read()->permission('workspace.settings')->handle(fn () => $this->driveSyncs()),

            Tool::make('get_lead_routing', 'Who gets new leads from each lead source (website forms, Cal.com): the owner, or round robin across chosen teammates, plus the next person in line. Read only; change it in Settings, Lead intake.')
                ->group('Workspace')->read()->permission('workspace.settings')->handle(fn () => $this->routing()),
        ];
    }

    /* ---------- boards ---------- */

    protected function pipelines(): TaskPipelineRepository
    {
        return app(TaskPipelineRepository::class);
    }

    protected function board(int $id): array
    {
        $board = $this->pipelines()->getModel()->newQuery()->findOrFail($id);

        return ['id' => $board->id, 'name' => $board->name, 'columns' => $board->stages, 'tasks_moving_to_general' => DB::table('workspace_task_states')->where('pipeline_id', $id)->count()];
    }

    public function boards(): array
    {
        $this->pipelines()->ensureDefaults($this->user()->id);
        $ids = $this->userIds();
        $open = DB::table('activities')->where('activities.type', 'lunch')->where('activities.is_done', 0)
            ->when($ids !== null, fn ($q) => $q->whereIn('activities.user_id', $ids))
            ->leftJoin('workspace_task_states as s', 's.activity_id', '=', 'activities.id')
            ->selectRaw('s.pipeline_id, count(*) as n')->groupBy('s.pipeline_id')->pluck('n', 'pipeline_id');
        $general = ['id' => 0, 'name' => 'General', 'is_general' => true, 'columns' => collect(TaskState::STATUSES)->map(fn ($name, $key) => ['key' => $key, 'name' => $name, 'done' => $key === 'done'])->values()->all(), 'open_tasks' => (int) ($open[''] ?? 0)];

        return ['boards' => $this->pipelines()->ordered()->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'is_general' => false, 'columns' => $b->stages, 'open_tasks' => (int) ($open[$b->id] ?? 0)])->push($general)->values()->all()];
    }

    protected function createBoard(array $a, Context $c): array
    {
        $result = Internal::call(TaskController::class, 'storePipeline', ['name' => $a['name'], 'stages' => $a['columns']]);
        $id = (int) $result['pipeline']['id'];
        $c->undo(Undo::created('workspace_task_pipelines', $id, 'task board'));

        return ['ok' => true, 'action' => 'created', 'entity' => 'task_board', 'id' => $id, 'board' => $result['pipeline'], 'changes' => ['task_board' => ['from' => null, 'to' => $a['name']]]];
    }

    protected function updateBoard(array $a, Context $c): array
    {
        $before = $this->board((int) $a['board_id']);
        $undo = Undo::capture(['workspace_task_pipelines' => ['id' => $before['id']]]);
        $result = Internal::call(TaskController::class, 'updatePipeline', ['name' => $a['name'] ?? $before['name'], 'stages' => $a['columns'] ?? $before['columns']], ['id' => $before['id']]);
        $c->undo($undo);

        return $this->changed('task_board', $before['id'], 'updated', $this->diff(['name' => $before['name'], 'columns' => array_column($before['columns'], 'name')], ['name' => $result['pipeline']['name'], 'columns' => array_column($result['pipeline']['stages'], 'name')]));
    }

    protected function deleteBoard(int $id, Context $c): array
    {
        $before = $this->board($id);
        $snapshot = Snapshot::take(['workspace_task_pipelines' => ['id' => $id]]);
        $states = Undo::capture(['workspace_task_states' => ['pipeline_id' => $id]]);
        Internal::call(TaskController::class, 'destroyPipeline', [], ['id' => $id]);
        $c->undo(['steps' => array_merge([['op' => 'snapshot', 'snapshot' => $snapshot]], $states['steps'])]);

        return $this->changed('task_board', $id, 'deleted', ['task_board' => ['from' => $before['name'], 'to' => null]], ['tasks_moved_to_general' => $before['tasks_moving_to_general']]);
    }

    /** Board id and column for a task, or null when unchanged. Accepts a board name as well as an id. */
    public function resolveBoard(array $a): ?int
    {
        if (array_key_exists('board_id', $a) && $a['board_id'] !== null) {
            $id = (int) $a['board_id'];
            abort_if($id && ! $this->pipelines()->getModel()->newQuery()->whereKey($id)->exists(), 422, 'No task board with id '.$id.'. Call list_task_boards.');

            return $id ?: 0;
        }
        if (! empty($a['board'])) {
            $name = mb_strtolower(trim($a['board']));
            if ($name === 'general') {
                return 0;
            }
            $board = $this->pipelines()->ordered()->first(fn ($b) => mb_strtolower(trim($b->name)) === $name);
            abort_unless($board, 422, 'No task board named "'.$a['board'].'". Call list_task_boards.');

            return $board->id;
        }

        return null;
    }

    protected function moveTask(array $a, Context $c): array
    {
        $activities = app(Activities::class);
        $id = (int) $a['task_id'];
        $before = $activities->presentTaskPublic($id);
        $undo = Undo::capture(['activities' => ['id' => $id], 'workspace_task_states' => ['activity_id' => $id]]);
        $boardId = $this->resolveBoard($a) ?? (int) ($before['board_id'] ?? 0);
        $pipeline = $boardId ? $this->pipelines()->getModel()->newQuery()->find($boardId) : null;
        $columns = $pipeline ? $pipeline->stages : collect(TaskState::STATUSES)->map(fn ($n, $k) => ['key' => $k, 'name' => $n, 'done' => $k === 'done'])->values()->all();
        $column = $a['column'] ?? null;
        if ($column === null) {
            $column = $boardId === (int) ($before['board_id'] ?? 0) ? $before['column'] : ($pipeline ? $pipeline->fallback($before['status'] === 'done')['key'] : ($before['status'] === 'done' ? 'done' : 'todo'));
        }
        abort_unless(collect($columns)->contains('key', $column), 422, 'No column "'.$column.'" on that board. Columns: '.implode(', ', array_column($columns, 'key')).'.');

        $moved = Internal::call(TaskController::class, 'move', ['pipeline_id' => $boardId ?: null, 'column' => $column], ['id' => $id]);
        $after = $activities->presentTaskPublic($id);
        $c->undo($undo);

        return $this->changed('task', $id, 'moved', $this->diff(collect($before)->only(['board', 'column', 'status'])->all(), collect($after)->only(['board', 'column', 'status'])->all()), ['title' => $after['title']] + (! empty($moved['earned']) ? ['points_earned' => $moved['earned']] : []));
    }

    /* ---------- workspace setup ---------- */

    protected function integrations(Context $c): array
    {
        $cards = app(IntegrationHub::class)->cards($c->user->id, bouncer()->hasPermission('workspace.settings'), app(Tenancy::class)->isMain());

        return ['integrations' => collect($cards)->map(fn ($card) => ['key' => $card['key'], 'name' => $card['name'], 'group' => $card['group'], 'connected' => (bool) $card['on'], 'status' => $card['status'], 'what_it_does' => $card['blurb'], 'settings_url' => $card['route']])->all(),
            'features' => ['wholesaling' => rescue(fn () => Wholesaling::enabled(), false, false), 'task_boards' => $this->pipelines()->ordered()->pluck('name')->all()]];
    }

    protected function driveSyncs(): array
    {
        $date = fn ($v) => $v ? Carbon::parse($v)->toIso8601String() : null;

        return ['syncs' => DB::table('workspace_records')->where('kind', DriveSync::KIND)->orderBy('title')->get()->map(function ($r) use ($date) {
            $d = json_decode($r->data ?? '[]', true) ?: [];

            return ['id' => $r->id, 'file' => $r->title, 'tab' => $d['tab'] ?? null, 'status' => $r->status, 'syncing_now' => ! empty($d['syncing']),
                'every_minutes' => (int) ($d['interval'] ?? 60) ?: null, 'next_sync_at' => $date($r->due_at), 'last_synced_at' => $date($d['last_synced_at'] ?? null),
                'last_run' => $d['last_run'] ?? null, 'totals' => $d['totals'] ?? null, 'last_error' => $d['last_error'] ?? null, 'owner_id' => $r->user_id];
        })->all()];
    }

    protected function routing(): array
    {
        $users = DB::table('users')->pluck('name', 'id');

        return ['sources' => DB::table('workspace_connections')->where('kind', 'ingestion')->orderBy('id')->get()->map(function ($r) use ($users) {
            $d = json_decode($r->data ?? '[]', true) ?: [];
            $robin = ($d['assign'] ?? 'owner') === 'round_robin';
            $team = array_map('intval', (array) ($d['round_robin'] ?? []));

            return ['id' => $r->id, 'source' => $d['label'] ?? $r->provider, 'provider' => $r->provider, 'owner' => $users[$r->user_id] ?? null,
                'assign' => $robin ? 'round_robin' : 'owner', 'round_robin_team' => $robin ? array_values(array_map(fn ($id) => ['id' => $id, 'name' => $users[$id] ?? null], $team)) : [],
                'last_assigned' => $robin && ! empty($d['rr_last']) ? ($users[$d['rr_last']] ?? null) : null];
        })->all()];
    }
}
