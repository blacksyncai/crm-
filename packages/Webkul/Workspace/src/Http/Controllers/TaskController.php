<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Models\TaskPipeline;
use Webkul\Workspace\Models\TaskState;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Repositories\TaskPipelineRepository;
use Webkul\Workspace\Repositories\TaskStateRepository;
use Webkul\Workspace\Services\Presenter;
use Webkul\Workspace\Services\TaskBoard;

/**
 * The task board: assign work to teammates, move it from To do to Done,
 * attach it to a client and earn points for finishing it.
 */
class TaskController extends Controller
{
    public function __construct(
        protected ActivityRepository $activities,
        protected TaskStateRepository $states,
        protected OrganizationRepository $organizations,
        protected UserRepository $users,
        protected TaskBoard $board,
        protected TaskPipelineRepository $pipelines,
    ) {}

    public function index(): View
    {
        $this->pipelines->ensureDefaults($this->currentUser()->id);

        return view('workspace::tasks.index', [
            'pipelines' => $this->pipelineList(),
            'assignees' => $this->assignees(),
            'statuses' => TaskState::STATUSES,
            'priorities' => TaskState::PRIORITIES,
            'defaultPoints' => TaskState::DEFAULT_POINTS,
            'canEdit' => bouncer()->hasPermission('workspace.edit'),
        ]);
    }

    /** Cards for every column, plus points and the leaderboard. Polled to stay in sync. */
    public function board(): JsonResponse
    {
        $filters = request()->validate([
            'assignee' => ['nullable', 'regex:/^(me|all|[0-9]+)$/'],
            'organization_id' => 'nullable|integer',
            'q' => 'nullable|string|max:100',
            'period' => 'nullable|in:week,month,all',
        ]);

        $query = $this->activities->getModel()->newQuery()
            ->where('activities.type', TaskBoard::TYPE)
            ->with('user')
            ->where(function ($query) {
                $query->where('activities.is_done', 0)->orWhereIn('activities.id', $this->states->getModel()->newQuery()->select('activity_id')->where('status', 'done')->where('completed_at', '>=', now()->subDays(14)));
            });
        $this->applyOwnerFilter($query, ($filters['assignee'] ?? 'all') === 'all' ? null : $filters['assignee'], 'activities.user_id');
        if (! empty($filters['organization_id'])) {
            $query->whereIn('activities.id', DB::table('workspace_organization_activities')->select('activity_id')->where('organization_id', $filters['organization_id']));
        }
        if (! empty($filters['q'])) {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn ($query) => $query->where('activities.title', 'like', $term)->orWhere('activities.comment', 'like', $term));
        }

        $activities = $query->orderBy('activities.schedule_from')->limit(500)->get();
        $states = $this->states->getModel()->newQuery()->whereIn('activity_id', $activities->pluck('id'))->get()->keyBy('activity_id');
        $clients = $this->clientsFor($activities->pluck('id'));

        $pipelines = $this->pipelines->ordered()->keyBy('id');
        $cards = $activities->map(fn ($activity) => $this->card($activity, $states->get($activity->id), $clients->get($activity->id), $pipelines));
        $columns = [];
        foreach (TaskState::STATUSES as $status => $label) {
            $columns[$status] = $cards->whereNull('pipeline_id')->where('status', $status)->sortBy([['position', 'asc'], ['due_sort', 'asc']])->values()->map(fn ($card) => collect($card)->except('due_sort'))->all();
        }

        return response()->json([
            'columns' => $columns,
            'cards' => $cards->sortBy([['position', 'asc'], ['due_sort', 'asc']])->values()->map(fn ($card) => collect($card)->except('due_sort'))->all(),
            'pipelines' => $this->pipelineList($pipelines->values()),
            'profile' => $this->board->profile($this->currentUser()->id),
            'leaderboard' => $this->board->leaderboard($filters['period'] ?? 'week', $this->authorizedUserIds()),
        ]);
    }

    public function store(): JsonResponse
    {
        $data = $this->validated();
        $state = DB::transaction(function () use ($data) {
            $due = $this->due($data);
            Event::dispatch('activity.create.before');
            $activity = $this->activities->create([
                'type' => TaskBoard::TYPE,
                'title' => $data['title'],
                'comment' => $data['comment'] ?? null,
                'schedule_from' => $due,
                'schedule_to' => $due?->copy()->addMinutes(30),
                'is_done' => 0,
                'user_id' => $data['user_id'] ?? $this->currentUser()->id,
            ]);
            $this->attachClient($activity->id, $data['organization_id'] ?? null);
            $state = $this->board->state($activity);
            $pipeline = ! empty($data['pipeline_id']) ? $this->pipeline($data['pipeline_id']) : null;
            $stage = $pipeline ? ($pipeline->stage($data['stage'] ?? null) ?? $pipeline->fallback(false)) : null;
            if ($stage && $stage['done']) {
                $stage = $pipeline->fallback(false);
            }
            $state->fill([
                'pipeline_id' => $pipeline?->id,
                'stage' => $stage['key'] ?? null,
                'status' => $pipeline ? $this->statusFor($pipeline, $stage) : ($data['status'] ?? 'todo'),
                'priority' => $data['priority'] ?? 'normal',
                'points' => $data['points'] ?? TaskState::DEFAULT_POINTS[$data['priority'] ?? 'normal'],
                'position' => (int) $this->states->getModel()->newQuery()->min('position') - 1,
                'created_by' => $this->currentUser()->id,
            ])->save();
            Event::dispatch('activity.create.after', $activity);
            $this->logEvent($activity->id, 'created this task');

            return $state;
        });

        return response()->json(['message' => 'Task added.', 'id' => $state->activity_id]);
    }

    public function update(int $id): JsonResponse
    {
        $activity = $this->task($id);
        $data = $this->validated(true);
        $this->logChanges($activity, $data);
        DB::transaction(function () use ($activity, $data) {
            $values = array_intersect_key($data, array_flip(['title', 'comment', 'user_id']));
            if (array_key_exists('due', $data)) {
                $due = $this->due($data);
                $values += ['schedule_from' => $due, 'schedule_to' => $due?->copy()->addMinutes(30)];
            }
            if ($values) {
                Event::dispatch('activity.update.before', $activity->id);
                $activity = $this->activities->update($values, $activity->id);
                Event::dispatch('activity.update.after', $activity);
            }
            if (array_key_exists('organization_id', $data)) {
                DB::table('workspace_organization_activities')->where('activity_id', $activity->id)->delete();
                $this->attachClient($activity->id, $data['organization_id']);
            }
            $state = $this->board->state($activity);
            $state->fill(array_intersect_key($data, array_flip(['priority', 'points'])));
            if (array_key_exists('pipeline_id', $data) && (int) $data['pipeline_id'] !== (int) $state->pipeline_id) {
                // Another board: the task keeps being done or open, and lands in that board's first open column.
                $pipeline = $data['pipeline_id'] ? $this->pipeline($data['pipeline_id']) : null;
                $done = (bool) $activity->is_done;
                $stage = $pipeline?->fallback($done);
                $state->fill(['pipeline_id' => $pipeline?->id, 'stage' => $stage['key'] ?? null]);
                if (! $done) {
                    $state->status = $pipeline ? $this->statusFor($pipeline, $stage) : 'todo';
                }
            }
            $state->save();
        });

        return response()->json(['message' => 'Task saved.']);
    }

    /** Drop a card into a column (and order). Moving into Done finishes it and awards points. */
    public function move(int $id): JsonResponse
    {
        $activity = $this->task($id);
        $data = request()->validate([
            'pipeline_id' => 'nullable|integer',
            'column' => 'nullable|string|max:40',
            'status' => ['required_without:column', 'nullable', Rule::in(array_keys(TaskState::STATUSES))],
            'order' => 'nullable|array|max:500',
            'order.*' => 'integer',
        ]);
        $before = $this->board->state($activity);
        $earned = 0;
        // A custom board's column decides the task's state: its finish line means done; the rest are open.
        $pipeline = ! empty($data['pipeline_id']) ? $this->pipeline($data['pipeline_id']) : null;
        $stage = null;
        if ($pipeline) {
            $stage = $pipeline->stage($data['column'] ?? null);
            abort_unless($stage, 422, 'That column is not on this board any more. Refresh the page.');
            $data['status'] = $this->statusFor($pipeline, $stage);
        } elseif (! empty($data['column'])) {
            abort_unless(array_key_exists($data['column'], TaskState::STATUSES), 422, 'Unknown column.');
            $data['status'] = $data['column'];
        }

        DB::transaction(function () use ($activity, $data, $before, $pipeline, $stage, &$earned) {
            $finishing = $data['status'] === 'done' && ! $activity->is_done;
            $reopening = $data['status'] !== 'done' && $activity->is_done;
            if ($finishing || $reopening) {
                Event::dispatch('activity.update.before', $activity->id);
                $activity = $this->activities->update(['is_done' => $finishing ? 1 : 0], $activity->id);
                Event::dispatch('activity.update.after', $activity);
            }
            // The model listener does the same when events run; doing it here keeps the
            // board correct even where they are muted. Both are idempotent.
            if ($data['status'] === 'done') {
                $this->board->complete($activity, $this->currentUser()->id);
            } elseif ($reopening || $before->status === 'done') {
                $this->board->reopen($activity, $data['status']);
            } else {
                $this->board->state($activity)->update(['status' => $data['status']]);
            }
            $this->board->state($activity)->update(['pipeline_id' => $pipeline?->id, 'stage' => $stage['key'] ?? null]);

            if (! empty($data['order'])) {
                $visible = $this->visibleTaskIds($data['order']);
                foreach (array_values(array_intersect($data['order'], $visible)) as $position => $taskId) {
                    $this->states->getModel()->newQuery()->updateOrCreate(['activity_id' => $taskId], ['position' => $position]);
                }
            }
        });

        $after = $this->board->state($activity->fresh());
        if ($after->status !== $before->status || $after->stage !== $before->stage || (int) $after->pipeline_id !== (int) $before->pipeline_id) {
            $name = $stage['name'] ?? (TaskState::STATUSES[$after->status] ?? $after->status);
            $this->logEvent($activity->id, $after->status === 'done' ? 'finished this task' : ($before->status === 'done' ? 'reopened this in '.$name : 'moved this to '.$name));
        }
        if ($data['status'] === 'done' && $before->points_awarded === null && $after->points_awarded !== null) {
            $earned = $after->points_awarded;
        }

        return response()->json([
            'message' => $earned ? '+'.$earned.' points' : 'Task moved.',
            'earned' => $earned,
            'profile' => $this->board->profile($this->currentUser()->id),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $activity = $this->task($id);
        Event::dispatch('activity.delete.before', $activity->id);
        $this->activities->delete($activity->id);
        DB::table('workspace_records')->whereIn('kind', ['task_item', 'task_comment', 'task_event'])->where('data->activity_id', $activity->id)->delete();
        Event::dispatch('activity.delete.after', $activity->id);

        return response()->json(['message' => 'Task deleted.']);
    }

    /* ---------- Checklist and comments inside a task ---------- */

    public function details(int $id): JsonResponse
    {
        $activity = $this->task($id);
        $rows = DB::table('workspace_records')->whereIn('kind', ['task_item', 'task_comment', 'task_event'])->where('data->activity_id', $activity->id)->orderBy('id')->get();
        $users = DB::table('users')->whereIn('id', $rows->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return response()->json([
            'items' => $rows->where('kind', 'task_item')->values()->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'done' => $r->status === 'done']),
            'comments' => $rows->where('kind', 'task_comment')->values()->map(fn ($r) => ['id' => $r->id, 'body' => (string) (json_decode((string) $r->data, true)['body'] ?? ''), 'author' => $users[$r->user_id] ?? 'Someone',
                'mine' => (int) $r->user_id === (int) $this->currentUser()->id, 'when' => Carbon::parse($r->created_at)->diffForHumans()]),
            'feed' => $rows->whereIn('kind', ['task_comment', 'task_event'])->values()->map(fn ($r) => [
                'type' => $r->kind === 'task_comment' ? 'comment' : 'event',
                'author' => (int) $r->user_id === (int) $this->currentUser()->id ? 'You' : ($users[$r->user_id] ?? 'Someone'),
                'text' => $r->kind === 'task_comment' ? (string) (json_decode((string) $r->data, true)['body'] ?? '') : $r->title,
                'when' => Carbon::parse($r->created_at)->diffForHumans(),
                'at' => Carbon::parse($r->created_at)->format('M j, g:i A'),
            ]),
        ]);
    }

    public function addItem(int $id): JsonResponse
    {
        $activity = $this->task($id);
        $title = request()->validate(['title' => 'required|string|max:255'])['title'];
        abort_if(DB::table('workspace_records')->where('kind', 'task_item')->where('data->activity_id', $activity->id)->count() >= 100, 422, 'A task can hold up to 100 checklist items.');
        DB::table('workspace_records')->insert(['kind' => 'task_item', 'title' => $title, 'status' => 'open', 'user_id' => $this->currentUser()->id, 'data' => json_encode(['activity_id' => $activity->id]), 'created_at' => now(), 'updated_at' => now()]);

        return $this->details($activity->id);
    }

    public function updateItem(int $itemId): JsonResponse
    {
        $item = DB::table('workspace_records')->where('kind', 'task_item')->where('id', $itemId)->first() ?? abort(404);
        $activityId = (int) (json_decode((string) $item->data, true)['activity_id'] ?? 0);
        $this->task($activityId);
        $data = request()->validate(['done' => 'sometimes|boolean', 'title' => 'sometimes|string|max:255', 'delete' => 'sometimes|boolean']);
        if (! empty($data['delete'])) {
            DB::table('workspace_records')->where('id', $itemId)->delete();
        } else {
            DB::table('workspace_records')->where('id', $itemId)->update(array_filter(['status' => isset($data['done']) ? ($data['done'] ? 'done' : 'open') : null, 'title' => $data['title'] ?? null]) + ['updated_at' => now()]);
        }

        return $this->details($activityId);
    }

    public function addComment(int $id): JsonResponse
    {
        $activity = $this->task($id);
        $body = request()->validate(['body' => 'required|string|max:5000'])['body'];
        DB::table('workspace_records')->insert(['kind' => 'task_comment', 'title' => 'Comment', 'status' => 'active', 'user_id' => $this->currentUser()->id, 'data' => json_encode(['activity_id' => $activity->id, 'body' => $body]), 'created_at' => now(), 'updated_at' => now()]);
        // Let the assignee know when someone else comments on their task.
        if ($activity->user_id && (int) $activity->user_id !== (int) $this->currentUser()->id) {
            rescue(fn () => app(Notifier::class)->send($activity->user_id, 'task_comment', ['actor' => $this->currentUser()->name, 'name' => Str::limit((string) $activity->title, 60), 'comment' => Str::limit($body, 160)], route('admin.workspace.tasks.index', ['task' => $activity->id])), report: true);
        }

        return $this->details($activity->id);
    }

    /** A line in the task's activity history ("moved this to Review"). */
    protected function logEvent(int $activityId, string $text): void
    {
        rescue(fn () => DB::table('workspace_records')->insert(['kind' => 'task_event', 'title' => Str::limit($text, 250, ''), 'status' => 'active', 'user_id' => $this->currentUser()->id,
            'data' => json_encode(['activity_id' => $activityId]), 'created_at' => now(), 'updated_at' => now()]), report: true);
    }

    protected function logChanges($activity, array $data): void
    {
        if (isset($data['title']) && $data['title'] !== $activity->title) {
            $this->logEvent($activity->id, 'renamed this to “'.$data['title'].'”');
        }
        if (array_key_exists('user_id', $data) && (int) $data['user_id'] !== (int) $activity->user_id && $data['user_id']) {
            $this->logEvent($activity->id, 'assigned this to '.(DB::table('users')->where('id', $data['user_id'])->value('name') ?? 'someone'));
        }
        if (array_key_exists('due', $data)) {
            $old = $activity->schedule_from ? Carbon::parse($activity->schedule_from)->toDateString() : null;
            $new = $data['due'] ? Carbon::parse($data['due'])->toDateString() : null;
            if ($old !== $new) {
                $this->logEvent($activity->id, $new ? 'set the due date to '.Carbon::parse($new)->format('M j') : 'removed the due date');
            }
        }
        $state = $this->board->state($activity);
        if (isset($data['priority']) && $data['priority'] !== ($state->priority ?? 'normal')) {
            $this->logEvent($activity->id, 'set priority to '.(TaskState::PRIORITIES[$data['priority']] ?? $data['priority']));
        }
        if (array_key_exists('comment', $data) && (string) $data['comment'] !== (string) $activity->comment) {
            $this->logEvent($activity->id, 'updated the description');
        }
    }

    /** Checklist progress for each task card, loaded once per request. */
    protected ?Collection $checklists = null;

    protected function checklist(int $activityId): ?array
    {
        $this->checklists ??= DB::table('workspace_records')->where('kind', 'task_item')
            ->selectRaw("CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.activity_id')) AS UNSIGNED) as aid, count(*) as total, sum(status = 'done') as done")->groupBy('aid')->get()->keyBy('aid');
        $row = $this->checklists->get($activityId);

        return $row ? ['done' => (int) $row->done, 'total' => (int) $row->total] : null;
    }

    /** Clients (companies) the user can see, for attaching a task. */
    public function clients(): JsonResponse
    {
        $term = trim((string) request('q'));
        $query = $this->scopeOwned($this->organizations->getModel()->newQuery())->orderBy('name')->limit(12);
        if ($term !== '') {
            $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%');
        }

        return response()->json(['data' => $query->get(['id', 'name'])->map(fn ($organization) => ['id' => $organization->id, 'name' => $organization->name])]);
    }

    protected function validated(bool $partial = false): array
    {
        $rule = fn (string $rule) => ($partial ? 'sometimes|' : '').$rule;
        $data = request()->validate([
            'title' => $rule('required|string|max:255'),
            'comment' => 'sometimes|nullable|string|max:65000',
            'user_id' => 'sometimes|nullable|integer',
            'organization_id' => 'sometimes|nullable|integer',
            'due' => 'sometimes|nullable|date',
            'priority' => ['sometimes', Rule::in(array_keys(TaskState::PRIORITIES))],
            'points' => 'sometimes|nullable|integer|min:1|max:500',
            'status' => ['sometimes', Rule::in(['todo', 'in_progress', 'review'])],
            'pipeline_id' => 'sometimes|nullable|integer',
            'stage' => 'sometimes|nullable|string|max:40',
        ]);
        if (! empty($data['pipeline_id'])) {
            $this->pipeline($data['pipeline_id']);
        }
        if (! empty($data['user_id'])) {
            abort_unless($this->assignees()->contains('id', (int) $data['user_id']), 422, 'Pick a teammate you can assign work to.');
        } else {
            unset($data['user_id']);
        }
        if (! empty($data['organization_id'])) {
            $organization = $this->organizations->findOrFail($data['organization_id']);
            $this->ensureOwnerVisible($organization->user_id);
        }
        if (array_key_exists('points', $data) && $data['points'] === null) {
            unset($data['points']);
        }

        return $data;
    }

    protected function due(array $data): ?Carbon
    {
        if (empty($data['due'])) {
            return null;
        }
        $due = Carbon::parse($data['due']);

        return strlen($data['due']) <= 10 ? $due->setTime(17, 0) : $due;
    }

    protected function task(int $id)
    {
        $activity = $this->activities->getModel()->newQuery()->where('type', TaskBoard::TYPE)->findOrFail($id);
        $this->ensureOwnerVisible($activity->user_id);

        return $activity;
    }

    protected function visibleTaskIds(array $ids): array
    {
        $query = $this->activities->getModel()->newQuery()->where('type', TaskBoard::TYPE)->whereIn('id', $ids);

        return $this->scopeOwned($query)->pluck('id')->all();
    }

    protected function attachClient(int $activityId, ?int $organizationId): void
    {
        if ($organizationId) {
            DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organizationId, 'activity_id' => $activityId]);
        }
    }

    /** People the current user may assign tasks to. */
    protected function assignees(): Collection
    {
        $query = $this->users->getModel()->newQuery()->where('status', 1)->orderBy('name');
        if (($ids = $this->authorizedUserIds()) !== null) {
            $query->whereIn('id', $ids);
        }

        return $query->get(['id', 'name', 'email']);
    }

    /** The client each task is attached to: directly, else through its contact. */
    protected function clientsFor(Collection $activityIds): Collection
    {
        $direct = DB::table('workspace_organization_activities as l')->join('organizations as o', 'o.id', '=', 'l.organization_id')
            ->whereIn('l.activity_id', $activityIds)->get(['l.activity_id', 'o.id', 'o.name'])->keyBy('activity_id');
        $viaContact = DB::table('person_activities as p')->join('persons as c', 'c.id', '=', 'p.person_id')->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->whereIn('p.activity_id', $activityIds->diff($direct->keys()))->get(['p.activity_id', 'o.id', 'o.name'])->keyBy('activity_id');

        return $direct->union($viaContact);
    }

    protected function card($activity, ?TaskState $state, $client, ?Collection $pipelines = null): array
    {
        $status = $activity->is_done ? 'done' : (($state && $state->status !== 'done') ? $state->status : 'todo');
        $pipeline = $state?->pipeline_id ? $pipelines?->get($state->pipeline_id) : null;
        // A task on a custom board sits in its saved column; a removed column, or a finish that happened
        // elsewhere (a reminder ticked off on the dashboard), puts it where its state says.
        $stage = $pipeline ? ($pipeline->stage($state->stage) ?? $pipeline->fallback($status === 'done')) : null;
        if ($stage && $stage['done'] !== ($status === 'done')) {
            $stage = $pipeline->fallback($status === 'done');
        }
        $due = $activity->schedule_from ? Carbon::parse($activity->schedule_from) : null;
        $priority = $state->priority ?? 'normal';

        return [
            'id' => $activity->id,
            'title' => $activity->title ?: 'Task',
            'comment' => (string) $activity->comment,
            'status' => $status,
            'pipeline_id' => $pipeline?->id,
            'column' => $stage['key'] ?? $status,
            'priority' => $priority,
            'points' => $state->points ?? TaskState::DEFAULT_POINTS[$priority],
            'points_awarded' => $state?->points_awarded,
            'checklist' => $this->checklist((int) $activity->id),
            'position' => $state->position ?? 0,
            'due' => $due?->toIso8601String(),
            'due_label' => $due ? ($due->isToday() ? 'Today' : ($due->isTomorrow() ? 'Tomorrow' : ($due->isYesterday() ? 'Yesterday' : $due->format($due->year === now()->year ? 'M j' : 'M j, Y')))) : null,
            'overdue' => $due && $status !== 'done' && $due->lt(now()->startOfDay()),
            'due_sort' => $due?->timestamp ?? PHP_INT_MAX,
            'assignee' => $activity->user ? ['id' => $activity->user->id, 'name' => $activity->user->name, 'initials' => Presenter::initials($activity->user->name), 'color' => Presenter::avatarColor($activity->user->name)] : null,
            'client' => $client ? ['id' => (int) $client->id, 'name' => $client->name, 'url' => route('admin.workspace.leads.view', $client->id)] : null,
        ];
    }

    /* ---------- Task boards (pipelines) ---------- */

    public function storePipeline(): JsonResponse
    {
        $data = $this->pipelineData();
        $pipeline = $this->pipelines->getModel()->newQuery()->create($data + ['position' => (int) $this->pipelines->getModel()->newQuery()->max('position') + 1, 'created_by' => $this->currentUser()->id]);

        return response()->json(['message' => 'Board created.', 'pipeline' => $this->pipelineList(collect([$pipeline]))[0]]);
    }

    public function updatePipeline(int $id): JsonResponse
    {
        $pipeline = $this->pipeline($id);
        $pipeline->fill($this->pipelineData())->save();

        return response()->json(['message' => 'Board saved.', 'pipeline' => $this->pipelineList(collect([$pipeline]))[0]]);
    }

    /** Deleting a board keeps its tasks: they go back to the General board, done or not as they were. */
    public function destroyPipeline(int $id): JsonResponse
    {
        $pipeline = $this->pipeline($id);
        DB::transaction(function () use ($pipeline) {
            $this->states->getModel()->newQuery()->where('pipeline_id', $pipeline->id)->where('status', '!=', 'done')->update(['pipeline_id' => null, 'stage' => null, 'status' => 'todo']);
            $this->states->getModel()->newQuery()->where('pipeline_id', $pipeline->id)->update(['pipeline_id' => null, 'stage' => null]);
            $pipeline->delete();
        });

        return response()->json(['message' => 'Board deleted. Its tasks moved to General.']);
    }

    protected function pipelineData(): array
    {
        $data = request()->validate([
            'name' => 'required|string|max:100',
            'stages' => 'required|array|min:2|max:12',
            'stages.*.name' => 'required|string|max:40',
            'stages.*.key' => 'nullable|string|max:40',
            'stages.*.done' => 'nullable|boolean',
        ], [
            'stages.min' => 'A board needs at least two columns: one to start in and one for done.',
            'stages.*.name.required' => 'Give every column a name.',
        ]);
        if (collect($data['stages'])->where('done', true)->count() > 1) {
            throw ValidationException::withMessages(['stages' => 'Only one column can mean done.']);
        }

        return ['name' => trim($data['name']), 'stages' => TaskPipelineRepository::stages($data['stages'])];
    }

    protected function pipeline($id): TaskPipeline
    {
        return $this->pipelines->getModel()->newQuery()->findOrFail((int) $id);
    }

    /** Boards for the page: General first (the four built-in columns), then the workspace's own. */
    protected function pipelineList(?Collection $pipelines = null): array
    {
        $pipelines ??= $this->pipelines->ordered();

        return $pipelines->map(fn (TaskPipeline $p) => ['id' => $p->id, 'name' => $p->name, 'stages' => $p->stages])->values()->all();
    }

    protected function statusFor(TaskPipeline $pipeline, ?array $stage): string
    {
        return $pipeline->statusFor($stage);
    }
}
