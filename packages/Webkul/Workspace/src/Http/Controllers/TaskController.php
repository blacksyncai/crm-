<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Models\TaskState;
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
    ) {}

    public function index(): View
    {
        return view('workspace::tasks.index', [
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

        $cards = $activities->map(fn ($activity) => $this->card($activity, $states->get($activity->id), $clients->get($activity->id)));
        $columns = [];
        foreach (TaskState::STATUSES as $status => $label) {
            $columns[$status] = $cards->where('status', $status)->sortBy([['position', 'asc'], ['due_sort', 'asc']])->values()->map(fn ($card) => collect($card)->except('due_sort'))->all();
        }

        return response()->json([
            'columns' => $columns,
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
            $state->fill([
                'status' => $data['status'] ?? 'todo',
                'priority' => $data['priority'] ?? 'normal',
                'points' => $data['points'] ?? TaskState::DEFAULT_POINTS[$data['priority'] ?? 'normal'],
                'position' => (int) $this->states->getModel()->newQuery()->min('position') - 1,
                'created_by' => $this->currentUser()->id,
            ])->save();
            Event::dispatch('activity.create.after', $activity);

            return $state;
        });

        return response()->json(['message' => 'Task added.', 'id' => $state->activity_id]);
    }

    public function update(int $id): JsonResponse
    {
        $activity = $this->task($id);
        $data = $this->validated(true);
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
            $state->fill(array_intersect_key($data, array_flip(['priority', 'points'])))->save();
        });

        return response()->json(['message' => 'Task saved.']);
    }

    /** Drop a card into a column (and order). Moving into Done finishes it and awards points. */
    public function move(int $id): JsonResponse
    {
        $activity = $this->task($id);
        $data = request()->validate([
            'status' => ['required', Rule::in(array_keys(TaskState::STATUSES))],
            'order' => 'nullable|array|max:500',
            'order.*' => 'integer',
        ]);
        $before = $this->board->state($activity);
        $earned = 0;

        DB::transaction(function () use ($activity, $data, $before, &$earned) {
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

            if (! empty($data['order'])) {
                $visible = $this->visibleTaskIds($data['order']);
                foreach (array_values(array_intersect($data['order'], $visible)) as $position => $taskId) {
                    $this->states->getModel()->newQuery()->updateOrCreate(['activity_id' => $taskId], ['position' => $position]);
                }
            }
        });

        $after = $this->board->state($activity->fresh());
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
        Event::dispatch('activity.delete.after', $activity->id);

        return response()->json(['message' => 'Task deleted.']);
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
        ]);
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

    protected function card($activity, ?TaskState $state, $client): array
    {
        $status = $activity->is_done ? 'done' : (($state && $state->status !== 'done') ? $state->status : 'todo');
        $due = $activity->schedule_from ? Carbon::parse($activity->schedule_from) : null;
        $priority = $state->priority ?? 'normal';

        return [
            'id' => $activity->id,
            'title' => $activity->title ?: 'Task',
            'comment' => (string) $activity->comment,
            'status' => $status,
            'priority' => $priority,
            'points' => $state->points ?? TaskState::DEFAULT_POINTS[$priority],
            'points_awarded' => $state?->points_awarded,
            'position' => $state->position ?? 0,
            'due' => $due?->toIso8601String(),
            'due_label' => $due ? ($due->isToday() ? 'Today' : ($due->isTomorrow() ? 'Tomorrow' : ($due->isYesterday() ? 'Yesterday' : $due->format($due->year === now()->year ? 'M j' : 'M j, Y')))) : null,
            'overdue' => $due && $status !== 'done' && $due->lt(now()->startOfDay()),
            'due_sort' => $due?->timestamp ?? PHP_INT_MAX,
            'assignee' => $activity->user ? ['id' => $activity->user->id, 'name' => $activity->user->name, 'initials' => Presenter::initials($activity->user->name), 'color' => Presenter::avatarColor($activity->user->name)] : null,
            'client' => $client ? ['id' => (int) $client->id, 'name' => $client->name, 'url' => route('admin.workspace.leads.view', $client->id)] : null,
        ];
    }
}
