<?php

namespace Webkul\Workspace\Mcp\Tools;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Workspace\Http\Controllers\TaskController;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Internal;
use Webkul\Workspace\Mcp\S;
use Webkul\Workspace\Mcp\Snapshot;
use Webkul\Workspace\Mcp\Tool;
use Webkul\Workspace\Mcp\Toolkit;
use Webkul\Workspace\Mcp\Undo;
use Webkul\Workspace\Models\TaskState;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Repositories\TaskPipelineRepository;
use Webkul\Workspace\Services\TaskBoard;

/** Notes, calls, tasks, follow-ups, reminders and support tickets. */
class Activities extends Toolkit
{
    public const TICKET_STATUSES = ['open', 'in_progress', 'waiting', 'resolved'];

    protected function targetArgs(): array
    {
        return [
            'company_id' => S::id('Company id.'),
            'lead_id' => S::id('Company id (older name for company_id).'),
            'contact_id' => S::id('Contact id.'),
            'opportunity_id' => S::id('Opportunity id.'),
        ];
    }

    public function tools(): array
    {
        $task = [
            'title' => S::string('Task title.', 255, 1),
            'notes' => S::text('Details.', 20000),
            'due_at' => S::string('Due date (YYYY-MM-DD, 5pm that day) or ISO date-time.', 40),
            'assignee_id' => S::id('Assign to this user (list_team_members). Default: you.'),
            'priority' => S::enum('Priority.', array_keys(TaskState::PRIORITIES)),
            'points' => S::integer('Points for finishing it (default by priority).', 1, 500),
        ];
        $board = [
            'board_id' => S::integer('Task board id from list_task_boards (0 for General).', 0),
            'board' => S::string('Or the board\'s name, e.g. "Client work", "Sales and follow-up", "Admin work".', 100),
            'column' => S::string('Column key on that board (from list_task_boards). Default: its first open column.', 40),
        ];

        return [
            Tool::make('add_note', 'Add a note to a company, contact or opportunity. It appears on their timeline.')
                ->group('Activity')->write()->args($this->targetArgs() + ['body' => S::text('Note text.', 40000), 'title' => S::string('Title.', 255)], ['body'])
                ->handle(fn (array $a, Context $c) => $this->log('note', $a, $c)),

            Tool::make('log_call', 'Log a call or meeting that already happened with a company, contact or opportunity. Does not place a call.')
                ->group('Activity')->write()->args($this->targetArgs() + [
                    'summary' => S::text('What was discussed.', 40000), 'title' => S::string('Title.', 255),
                    'kind' => S::enum('call (default) or meeting.', ['call', 'meeting']),
                    'occurred_at' => S::datetime('When it happened (default now)'),
                    'duration_minutes' => S::integer('Length in minutes.', 0, 1440),
                ], ['summary'])
                ->handle(fn (array $a, Context $c) => $this->log($a['kind'] ?? 'call', $a, $c)),

            Tool::make('list_tasks', 'List tasks with filters: assignee, status (open, overdue, due_today, done), record, due window. Defaults to your open tasks.')
                ->group('Tasks')->read()->args($this->targetArgs() + [
                    'assignee_id' => S::id('Assignee user id.'),
                    'everyone' => S::boolean('Include all teammates you can see, not just you.'),
                    'status' => S::enum('Which tasks (default open).', ['open', 'overdue', 'due_today', 'upcoming', 'done', 'all']),
                    'due_before' => S::date('Due on or before'),
                    'due_after' => S::date('Due on or after'),
                    'board_id' => S::integer('Only tasks on this board (0 for General).', 0),
                    'board' => S::string('Or the board\'s name.', 100),
                ] + S::paging(['due_at', 'created_at', 'updated_at']))
                ->handle(fn (array $a) => $this->tasks($a)),

            Tool::make('create_task', 'Create a task, optionally on a task board (Client work, Sales and follow-up, Admin work or a custom one; default General) and in a column, linked to a company, contact or opportunity, with assignee, due date, priority and points. Does not contact anyone.')
                ->group('Tasks')->write()->args($this->targetArgs() + $task + $board + ['body' => S::text('Details (older name for notes).', 20000)], ['title'])
                ->handle(fn (array $a, Context $c) => $this->createTask($a, $c)),

            Tool::make('update_task', 'Change a task\'s title, details, due date, assignee, priority, points or linked company, move it to another board or column (board_id/board, column), or set its state (todo, in_progress, review, done). move_task does only the move.')
                ->group('Tasks')->write()->args(['task_id' => S::id('Task id.'), 'status' => S::enum('State: done finishes it, others reopen or move it on its current board.', array_keys(TaskState::STATUSES)), 'company_id' => S::id('Link to this company.')] + $task + $board, ['task_id'])
                ->handle(fn (array $a, Context $c) => $this->updateTask($a, $c)),

            Tool::make('complete_task', 'Mark a task done (awards its points to the assignee). Optionally add a closing note.')
                ->group('Tasks')->write()->args(['task_id' => S::id('Task id.'), 'note' => S::text('Closing note.', 5000)], ['task_id'])
                ->handle(fn (array $a, Context $c) => $this->updateTask(['task_id' => $a['task_id'], 'status' => 'done'] + (! empty($a['note']) ? ['append_note' => $a['note']] : []), $c)),

            Tool::make('delete_task', 'Delete a task. Asks for confirmation; undo_ai_change restores it.')
                ->group('Tasks')->manage()->destructive()->args(['task_id' => S::id('Task id.')], ['task_id'])
                ->confirmAlways(fn (array $a) => ['delete_task' => $this->presentActivity($this->task((int) $a['task_id']))])
                ->handle(fn (array $a, Context $c) => $this->deleteTask((int) $a['task_id'], $c)),

            Tool::make('schedule_follow_up', 'Set a follow-up or reminder: creates a due task for the record (on the Sales and follow-up board when the workspace has one) and sets the company\'s next follow-up date, so it shows on Today and in follow-up lists.')
                ->group('Tasks')->write()->args($this->targetArgs() + [
                    'due_at' => S::string('When (YYYY-MM-DD or ISO date-time).', 40),
                    'in_days' => S::integer('Or: this many days from today.', 0, 365),
                    'title' => S::string('Title (default "Follow up with …").', 255),
                    'notes' => S::text('What to follow up on.', 5000),
                    'assignee_id' => S::id('Who should follow up (default the record owner or you).'),
                    'priority' => S::enum('Priority.', array_keys(TaskState::PRIORITIES)),
                ])
                ->handle(fn (array $a, Context $c) => $this->followUp($a, $c)),

            Tool::make('list_tickets', 'Support tickets for companies you can see, filtered by status, company, priority or text, with paging.')
                ->group('Tickets')->read()->args([
                    'status' => S::enum('Status.', self::TICKET_STATUSES),
                    'open_only' => S::boolean('Only unresolved tickets.'),
                    'company_id' => S::id('Company id.'),
                    'lead_id' => S::id('Company id (older name).'),
                    'priority' => S::enum('Priority.', ['low', 'normal', 'high', 'urgent']),
                    'query' => S::string('Title contains.', 200),
                ] + S::paging(['created_at', 'updated_at', 'due_at']))
                ->handle(fn (array $a) => $this->tickets($a)),

            Tool::make('create_ticket', 'Open a support ticket for a company.')
                ->group('Tickets')->write()->args([
                    'company_id' => S::id('Company id.'), 'lead_id' => S::id('Company id (older name).'),
                    'title' => S::string('Ticket title.', 255, 1), 'body' => S::text('Description.', 40000),
                    'priority' => S::enum('Priority.', ['low', 'normal', 'high', 'urgent']), 'due_at' => S::date('Due date'),
                    'assignee_id' => S::id('Assign to this user.'),
                ], ['title'])
                ->handle(fn (array $a, Context $c) => $this->createTicket($a, $c)),

            Tool::make('update_ticket', 'Change a ticket\'s status, title, priority, due date or assignee, and/or add a comment. Returns previous and new values.')
                ->group('Tickets')->write()->args([
                    'ticket_id' => S::id('Ticket id.'), 'status' => S::enum('Status.', self::TICKET_STATUSES), 'title' => S::string('Title.', 255, 1),
                    'priority' => S::enum('Priority.', ['low', 'normal', 'high', 'urgent']), 'due_at' => S::date('Due date'),
                    'assignee_id' => S::id('Assign to this user.'), 'comment' => S::text('Comment to add.', 10000),
                ], ['ticket_id'])
                ->handle(fn (array $a, Context $c) => $this->updateTicket($a, $c)),
        ];
    }

    /** Resolves the record an activity is about: [companyId, contactId, opportunityId, label]. */
    protected function target(array $a, bool $required = true): array
    {
        $companyId = $a['company_id'] ?? $a['lead_id'] ?? null;
        $contactId = $a['contact_id'] ?? null;
        $dealId = $a['opportunity_id'] ?? null;
        $label = null;
        if ($dealId) {
            $deal = $this->deal((int) $dealId);
            $contactId ??= $deal->person_id;
            $companyId ??= $deal->person?->organization_id;
            $label = $deal->title;
        }
        if ($contactId) {
            $person = $this->contact((int) $contactId);
            $companyId ??= $person->organization_id;
            $label ??= $person->name;
        }
        if ($companyId) {
            $company = $this->company((int) $companyId);
            $label ??= $company->name;
            if (! $contactId && ! $dealId) {
                $contactId = DB::table('persons')->where('organization_id', $company->id)->orderBy('id')->value('id');
            }
        }
        abort_if($required && ! $companyId && ! $contactId && ! $dealId, 422, 'Say which record this is for: company_id, contact_id or opportunity_id.');

        return [$companyId ? (int) $companyId : null, $contactId ? (int) $contactId : null, $dealId ? (int) $dealId : null, $label];
    }

    protected function link(int $activityId, ?int $companyId, ?int $contactId, ?int $dealId): void
    {
        if ($companyId) {
            DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $companyId, 'activity_id' => $activityId]);
        }
        if ($contactId) {
            DB::table('person_activities')->insertOrIgnore(['person_id' => $contactId, 'activity_id' => $activityId]);
        }
        if ($dealId) {
            DB::table('lead_activities')->insertOrIgnore(['lead_id' => $dealId, 'activity_id' => $activityId]);
        }
    }

    protected function linked(int $activityId): array
    {
        return [
            'company_id' => DB::table('workspace_organization_activities')->where('activity_id', $activityId)->value('organization_id'),
            'contact_id' => DB::table('person_activities')->where('activity_id', $activityId)->value('person_id'),
            'opportunity_id' => DB::table('lead_activities')->where('activity_id', $activityId)->value('lead_id'),
        ];
    }

    protected function log(string $type, array $a, Context $c): array
    {
        [$companyId, $contactId, $dealId, $label] = $this->target($a);
        $at = ! empty($a['occurred_at']) ? Carbon::parse($a['occurred_at']) : now();
        $values = match ($type) {
            'note' => ['type' => 'note', 'title' => $a['title'] ?? 'Note', 'comment' => $a['body'], 'is_done' => 1],
            default => ['type' => $type, 'title' => $a['title'] ?? ucfirst($type).' with '.$label, 'comment' => $a['summary'], 'is_done' => 1, 'schedule_from' => $at, 'schedule_to' => $at->copy()->addMinutes((int) ($a['duration_minutes'] ?? 0))],
        };
        Event::dispatch('activity.create.before');
        $activity = app(ActivityRepository::class)->create($values + ['user_id' => $c->user->id]);
        $this->link($activity->id, $companyId, $contactId, $dealId);
        Event::dispatch('activity.create.after', $activity);
        if ($type !== 'note' && $companyId) {
            DB::table('workspace_lead_profiles')->where('organization_id', $companyId)->where(fn ($q) => $q->whereNull('last_contact_at')->orWhere('last_contact_at', '<', $at))->update(['last_contact_at' => $at]);
        }
        $c->undo(Undo::created('activities', $activity->id, $type));

        return ['ok' => true, 'action' => 'created', 'entity' => $type, 'id' => $activity->id, 'activity_id' => $activity->id, 'type' => $type, 'title' => $activity->title, 'about' => $label,
            'company_id' => $companyId, 'contact_id' => $contactId, 'opportunity_id' => $dealId, 'lead_id' => $companyId, 'changes' => [$type => ['from' => null, 'to' => $activity->title]]];
    }

    protected function task(int $id)
    {
        return $this->scope(ActivityProxy::modelClass()::query()->with('user')->where('type', TaskBoard::TYPE))->findOrFail($id);
    }

    protected function presentTask($activity): array
    {
        $state = DB::table('workspace_task_states')->where('activity_id', $activity->id)->first();
        $status = $activity->is_done ? 'done' : (($state && $state->status !== 'done') ? $state->status : 'todo');
        $pipeline = $state?->pipeline_id ? app(TaskPipelineRepository::class)->getModel()->newQuery()->find($state->pipeline_id) : null;
        $stage = $pipeline ? ($pipeline->stage($state->stage) ?? $pipeline->fallback($status === 'done')) : null;
        if ($stage && $stage['done'] !== ($status === 'done')) {
            $stage = $pipeline->fallback($status === 'done');
        }

        return $this->presentActivity($activity) + ['status' => $status, 'board_id' => $pipeline?->id ?? 0, 'board' => $pipeline?->name ?? 'General', 'column' => $stage['key'] ?? $status, 'column_name' => $stage['name'] ?? (TaskState::STATUSES[$status] ?? $status),
            'priority' => $state->priority ?? 'normal', 'points' => $state->points ?? null] + $this->linked($activity->id);
    }

    public function presentTaskPublic(int $id): array
    {
        return $this->presentTask($this->task($id));
    }

    protected function tasks(array $a): array
    {
        $query = $this->scope(ActivityProxy::modelClass()::query()->with('user')->where('activities.type', TaskBoard::TYPE));
        if (! empty($a['assignee_id'])) {
            $query->where('activities.user_id', $a['assignee_id']);
        } elseif (empty($a['everyone'])) {
            $query->where('activities.user_id', $this->user()->id);
        }
        $status = $a['status'] ?? 'open';
        match ($status) {
            'open' => $query->where('is_done', 0),
            'overdue' => $query->where('is_done', 0)->where('schedule_from', '<', now()),
            'due_today' => $query->where('is_done', 0)->whereBetween('schedule_from', [now()->startOfDay(), now()->endOfDay()]),
            'upcoming' => $query->where('is_done', 0)->where('schedule_from', '>', now()),
            'done' => $query->where('is_done', 1),
            default => null,
        };
        $companyId = $a['company_id'] ?? $a['lead_id'] ?? null;
        $query->when($companyId, fn ($q) => $q->whereIn('activities.id', DB::table('workspace_organization_activities')->select('activity_id')->where('organization_id', $companyId)))
            ->when(! empty($a['contact_id']), fn ($q) => $q->whereIn('activities.id', DB::table('person_activities')->select('activity_id')->where('person_id', $a['contact_id'])))
            ->when(! empty($a['opportunity_id']), fn ($q) => $q->whereIn('activities.id', DB::table('lead_activities')->select('activity_id')->where('lead_id', $a['opportunity_id'])))
            ->when(! empty($a['due_before']), fn ($q) => $q->where('schedule_from', '<=', Carbon::parse($a['due_before'])->endOfDay()))
            ->when(! empty($a['due_after']), fn ($q) => $q->where('schedule_from', '>=', Carbon::parse($a['due_after'])->startOfDay()));
        $boardId = app(Boards::class)->resolveBoard($a);
        if ($boardId !== null) {
            $onBoard = DB::table('workspace_task_states')->select('activity_id')->where('pipeline_id', $boardId);
            $boardId ? $query->whereIn('activities.id', $onBoard) : $query->whereNotIn('activities.id', DB::table('workspace_task_states')->select('activity_id')->whereNotNull('pipeline_id'));
        }
        $args = $a + ['sort' => 'due_at', 'direction' => 'asc'];

        return $this->paginate($query, $args, ['due_at' => 'activities.schedule_from', 'created_at' => 'activities.created_at', 'updated_at' => 'activities.updated_at'], fn ($t) => $this->presentTask($t), 'due_at');
    }

    public function createTask(array $a, Context $c): array
    {
        [$companyId, $contactId, $dealId, $label] = $this->target($a, false);
        $input = array_filter([
            'title' => $a['title'], 'comment' => $a['notes'] ?? $a['body'] ?? null, 'due' => $a['due_at'] ?? null,
            'user_id' => $this->assignee($a['assignee_id'] ?? null), 'organization_id' => $companyId,
            'priority' => $a['priority'] ?? null, 'points' => $a['points'] ?? null,
            'pipeline_id' => app(Boards::class)->resolveBoard($a) ?: null, 'stage' => $a['column'] ?? null,
        ], fn ($v) => $v !== null);
        if (! empty($input['pipeline_id']) && isset($input['stage'])) {
            $pipeline = app(TaskPipelineRepository::class)->getModel()->newQuery()->find($input['pipeline_id']);
            abort_unless($pipeline->stage($input['stage']), 422, 'No column "'.$input['stage'].'" on '.$pipeline->name.'. Columns: '.implode(', ', array_column($pipeline->stages, 'key')).'.');
        } elseif (empty($input['pipeline_id']) && isset($input['stage'])) {
            abort_unless(in_array($input['stage'], ['todo', 'in_progress', 'review'], true), 422, 'General columns for a new task: todo, in_progress, review.');
            $input['status'] = $input['stage'];
            unset($input['stage']);
        }
        $result = Internal::call(TaskController::class, 'store', $input);
        $id = (int) $result['id'];
        $this->link($id, null, $contactId, $dealId);
        $c->undo(Undo::created('activities', $id, 'task'));

        return ['ok' => true, 'action' => 'created', 'entity' => 'task', 'id' => $id, 'activity_id' => $id, 'about' => $label, 'lead_id' => $companyId] + $this->presentTask($this->task($id)) + ['changes' => ['task' => ['from' => null, 'to' => $a['title']]]];
    }

    protected function updateTask(array $a, Context $c): array
    {
        $activity = $this->task((int) $a['task_id']);
        $id = $activity->id;
        $before = $this->presentTask($activity);
        $undo = Undo::capture(['activities' => ['id' => $id], 'workspace_task_states' => ['activity_id' => $id]], ['workspace_organization_activities' => ['activity_id' => $id]]);

        $input = [];
        foreach (['title' => 'title', 'notes' => 'comment', 'due_at' => 'due', 'priority' => 'priority', 'points' => 'points', 'company_id' => 'organization_id'] as $arg => $field) {
            if (array_key_exists($arg, $a)) {
                $input[$field] = $a[$arg];
            }
        }
        if (! empty($a['append_note'])) {
            $input['comment'] = trim(($activity->comment ? $activity->comment."\n\n" : '').$a['append_note']);
        }
        if (! empty($a['assignee_id'])) {
            $input['user_id'] = $this->assignee($a['assignee_id']);
        }
        if ($input) {
            Internal::call(TaskController::class, 'update', $input, ['id' => $id]);
        }
        $earned = null;
        if (app(Boards::class)->resolveBoard($a) !== null || ! empty($a['column'])) {
            $moved = Internal::call(TaskController::class, 'move', $this->moveInput($a, $before), ['id' => $id]);
            $earned = $moved['earned'] ?? null;
            $a['status'] = null;
        }
        if (! empty($a['status']) && $a['status'] !== $before['status']) {
            // A state on a custom board lands in its done column or first open column.
            $boardNow = $this->presentTask($this->task($id));
            $moved = Internal::call(TaskController::class, 'move', $boardNow['board_id'] ? ['pipeline_id' => $boardNow['board_id'], 'column' => $this->columnForStatus($boardNow['board_id'], $a['status'])] : ['status' => $a['status']], ['id' => $id]);
            $earned = $moved['earned'] ?? null;
        }
        $after = $this->presentTask($this->task($id));
        $c->undo($undo);

        return $this->changed('task', $id, 'updated', $this->diff(collect($before)->except(['overdue'])->all(), collect($after)->except(['overdue'])->all()), ['title' => $after['title']] + ($earned ? ['points_earned' => $earned] : []));
    }

    protected function moveInput(array $a, array $before): array
    {
        $boardId = app(Boards::class)->resolveBoard($a) ?? $before['board_id'];
        $column = $a['column'] ?? (! empty($a['status']) ? null : ($boardId === $before['board_id'] ? $before['column'] : null));
        $done = ($a['status'] ?? $before['status']) === 'done';
        $column ??= $boardId ? $this->columnForStatus($boardId, $done ? 'done' : ($a['status'] ?? 'todo')) : ($a['status'] ?? ($done ? 'done' : 'todo'));

        return ['pipeline_id' => $boardId ?: null, 'column' => $column];
    }

    protected function columnForStatus(int $boardId, string $status): string
    {
        $pipeline = app(TaskPipelineRepository::class)->getModel()->newQuery()->findOrFail($boardId);

        return $pipeline->fallback($status === 'done')['key'];
    }

    protected function deleteTask(int $id, Context $c): array
    {
        $activity = $this->task($id);
        $snapshot = Snapshot::take(['activities' => ['id' => $id], 'workspace_task_states' => ['activity_id' => $id], 'workspace_organization_activities' => ['activity_id' => $id], 'person_activities' => ['activity_id' => $id], 'lead_activities' => ['activity_id' => $id], 'activity_participants' => ['activity_id' => $id]]);
        Internal::call(TaskController::class, 'destroy', [], ['id' => $id]);
        $c->undo(['steps' => [['op' => 'snapshot', 'snapshot' => $snapshot]]]);

        return $this->changed('task', $id, 'deleted', ['task' => ['from' => $activity->title, 'to' => null]]);
    }

    protected function followUp(array $a, Context $c): array
    {
        [$companyId, $contactId, $dealId, $label] = $this->target($a);
        abort_if(empty($a['due_at']) && ! isset($a['in_days']), 422, 'Give due_at or in_days.');
        $due = ! empty($a['due_at']) ? $a['due_at'] : now()->addDays((int) $a['in_days'])->toDateString();
        $owner = $a['assignee_id'] ?? ($companyId ? DB::table('organizations')->where('id', $companyId)->value('user_id') : null);
        $owner = $owner && $this->teammates()->whereKey($owner)->exists() ? $owner : $c->user->id;
        $profileUndo = $companyId ? Undo::capture([], ['workspace_lead_profiles' => ['organization_id' => $companyId]]) : ['steps' => []];

        $task = $this->createTask(['title' => $a['title'] ?? 'Follow up with '.$label, 'notes' => $a['notes'] ?? null, 'due_at' => $due, 'assignee_id' => $owner, 'priority' => $a['priority'] ?? null,
            'board_id' => app(TaskPipelineRepository::class)->forRole('sales'),
            'company_id' => $companyId, 'contact_id' => $contactId, 'opportunity_id' => $dealId], $c);
        $taskUndo = $c->undo;
        $previous = null;
        if ($companyId) {
            $dueAt = strlen($due) <= 10 ? Carbon::parse($due)->setTime(17, 0) : Carbon::parse($due);
            $previous = DB::table('workspace_lead_profiles')->where('organization_id', $companyId)->value('next_follow_up_at');
            DB::table('workspace_lead_profiles')->updateOrInsert(['organization_id' => $companyId], ['next_follow_up_at' => $dueAt, 'updated_at' => now()]);
        }
        $c->undo(Undo::combine($profileUndo, $taskUndo));

        return ['ok' => true, 'action' => 'scheduled', 'entity' => 'follow_up', 'id' => $task['id'], 'task_id' => $task['id'], 'about' => $label, 'due_at' => $task['due_at'], 'assignee' => $task['owner'],
            'company_id' => $companyId, 'contact_id' => $contactId, 'opportunity_id' => $dealId,
            'changes' => ['task' => ['from' => null, 'to' => $task['title']]] + ($companyId ? ['next_follow_up_at' => ['from' => $this->date($previous), 'to' => $task['due_at']]] : [])];
    }

    /* ---------- tickets ---------- */

    protected function presentTicket($record): array
    {
        $data = is_array($record->data) ? $record->data : (json_decode($record->data ?? '[]', true) ?: []);

        return [
            'id' => $record->id, 'type' => 'ticket', 'title' => $record->title, 'status' => $record->status, 'priority' => $data['priority'] ?? 'normal',
            'body' => isset($data['body']) ? mb_substr($data['body'], 0, 2000) : null, 'comments' => array_slice($data['comments'] ?? [], -10),
            'company_id' => $record->organization_id, 'company' => DB::table('organizations')->where('id', $record->organization_id)->value('name'),
            'assignee_id' => $record->user_id, 'assignee' => DB::table('users')->where('id', $record->user_id)->value('name'),
            'due_at' => $this->day($record->due_at), 'created_at' => $this->date($record->created_at), 'updated_at' => $this->date($record->updated_at),
        ];
    }

    protected function ticketQuery()
    {
        return app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'ticket')->whereIn('organization_id', $this->companies()->select('organizations.id'));
    }

    protected function tickets(array $a): array
    {
        $companyId = $a['company_id'] ?? $a['lead_id'] ?? null;
        $query = $this->ticketQuery()
            ->when(! empty($a['status']), fn ($q) => $q->where('status', $a['status']))
            ->when(! empty($a['open_only']), fn ($q) => $q->where('status', '!=', 'resolved'))
            ->when($companyId, fn ($q) => $q->where('organization_id', $companyId))
            ->when(! empty($a['priority']), fn ($q) => $q->where('data->priority', $a['priority']))
            ->when(! empty($a['query']), fn ($q) => $q->where('title', 'like', $this->like($a['query'])));

        return $this->paginate($query, $a, ['created_at' => 'created_at', 'updated_at' => 'updated_at', 'due_at' => 'due_at'], fn ($r) => $this->presentTicket($r), 'created_at');
    }

    protected function createTicket(array $a, Context $c): array
    {
        $companyId = $a['company_id'] ?? $a['lead_id'] ?? null;
        abort_unless($companyId, 422, 'Give company_id for the ticket.');
        $company = $this->company((int) $companyId);
        $record = app(RecordRepository::class)->create(['kind' => 'ticket', 'organization_id' => $company->id, 'title' => trim($a['title']), 'user_id' => $this->assignee($a['assignee_id'] ?? null) ?? $c->user->id,
            'status' => 'open', 'due_at' => $a['due_at'] ?? null, 'data' => ['body' => $a['body'] ?? '', 'priority' => $a['priority'] ?? 'normal', 'source' => 'ai_assistant']]);
        $c->undo(Undo::created('workspace_records', $record->id, 'ticket'));

        return ['ok' => true, 'action' => 'created', 'entity' => 'ticket', 'id' => $record->id, 'kind' => 'ticket', 'organization_id' => $company->id, 'title' => $record->title, 'status' => 'open', 'company' => $company->name, 'changes' => ['ticket' => ['from' => null, 'to' => $record->title]]];
    }

    protected function updateTicket(array $a, Context $c): array
    {
        $record = $this->ticketQuery()->findOrFail((int) $a['ticket_id']);
        $before = $this->presentTicket($record);
        $undo = Undo::capture(['workspace_records' => ['id' => $record->id]]);
        $data = is_array($record->data) ? $record->data : (json_decode($record->data ?? '[]', true) ?: []);
        $values = [];
        foreach (['status', 'title', 'due_at'] as $key) {
            if (array_key_exists($key, $a)) {
                $values[$key] = $a[$key];
            }
        }
        if (! empty($a['assignee_id'])) {
            $values['user_id'] = $this->assignee($a['assignee_id']);
        }
        if (! empty($a['priority'])) {
            $data['priority'] = $a['priority'];
        }
        if (! empty($a['comment'])) {
            $data['comments'] = array_merge($data['comments'] ?? [], [['by' => $c->user->name, 'at' => now()->toIso8601String(), 'text' => $a['comment'], 'via' => 'ai_assistant']]);
        }
        $record->fill($values + ['data' => $data])->save();
        $after = $this->presentTicket($record->fresh());
        $c->undo($undo);
        $changes = $this->diff(collect($before)->except(['updated_at', 'comments'])->all(), collect($after)->except(['updated_at', 'comments'])->all());
        if (! empty($a['comment'])) {
            $changes['comments'] = ['from' => count($before['comments']), 'to' => count($after['comments'])];
        }

        return $this->changed('ticket', $record->id, 'updated', $changes, ['title' => $after['title'], 'status' => $after['status']]);
    }
}
