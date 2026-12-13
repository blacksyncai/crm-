<?php

namespace Webkul\Workspace\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Models\TaskState;
use Webkul\Workspace\Repositories\TaskStateRepository;

/**
 * Board state and points for tasks (Krayin activities of type "lunch").
 */
class TaskBoard
{
    public const TYPE = 'lunch';

    public function __construct(protected TaskStateRepository $states) {}

    /** The board state for a task, created from its done flag when missing. */
    public function state($activity): TaskState
    {
        return $this->states->getModel()->newQuery()->firstOrCreate(
            ['activity_id' => $activity->id],
            ['status' => $activity->is_done ? 'done' : 'todo', 'points' => TaskState::DEFAULT_POINTS['normal'], 'completed_at' => $activity->is_done ? ($activity->updated_at ?? now()) : null]
        );
    }

    /** Points for finishing a task now: its value plus the on-time bonus. */
    public function award($activity, TaskState $state, ?Carbon $at = null): int
    {
        $at ??= now();
        $onTime = ! $activity->schedule_from || $at->lte(Carbon::parse($activity->schedule_from)->endOfDay());

        return $state->points + ($onTime ? (int) round($state->points * TaskState::ON_TIME_BONUS) : 0);
    }

    /** Mark done and award points to the assignee once. Returns points awarded now (0 if already awarded). */
    public function complete($activity, ?int $byUserId): int
    {
        return DB::transaction(function () use ($activity, $byUserId) {
            $state = $this->state($activity);
            $state = $this->states->getModel()->newQuery()->lockForUpdate()->findOrFail($state->id);
            $earned = 0;
            if ($state->points_awarded === null && $activity->user_id) {
                $earned = $this->award($activity, $state);
                $state->points_awarded = $earned;
                $state->awarded_to = $activity->user_id;
            }
            $state->status = 'done';
            $state->completed_at ??= now();
            $state->completed_by ??= $byUserId;
            $state->save();

            return $earned;
        });
    }

    /** Move back out of Done: the points come back off. */
    public function reopen($activity, string $status = 'todo'): void
    {
        $state = $this->state($activity);
        $state->fill(['status' => $status, 'points_awarded' => null, 'awarded_to' => null, 'completed_at' => null, 'completed_by' => null])->save();
    }

    /**
     * Points per person for a period: week (since Monday), month or all time.
     *
     * @return array<int, array{user_id: int, name: string, points: int, done: int}>
     */
    public function leaderboard(string $period, ?array $userIds = null): array
    {
        $query = DB::table('workspace_task_states as s')
            ->join('users as u', 'u.id', '=', 's.awarded_to')
            ->whereNotNull('s.points_awarded')
            ->where('u.status', 1)
            ->groupBy('u.id', 'u.name')
            ->selectRaw('u.id as user_id, u.name, SUM(s.points_awarded) as points, COUNT(*) as done')
            ->orderByDesc('points')
            ->limit(10);
        if ($period === 'week') {
            $query->where('s.completed_at', '>=', now()->startOfWeek());
        } elseif ($period === 'month') {
            $query->where('s.completed_at', '>=', now()->startOfMonth());
        }
        if ($userIds !== null) {
            $query->whereIn('u.id', $userIds);
        }

        return $query->get()->map(fn ($row) => ['user_id' => (int) $row->user_id, 'name' => $row->name, 'initials' => Presenter::initials($row->name), 'color' => Presenter::avatarColor($row->name), 'points' => (int) $row->points, 'done' => (int) $row->done])->all();
    }

    /** All-time points and level for one person. */
    public function profile(int $userId): array
    {
        $points = (int) DB::table('workspace_task_states')->where('awarded_to', $userId)->sum('points_awarded');
        $week = (int) DB::table('workspace_task_states')->where('awarded_to', $userId)->where('completed_at', '>=', now()->startOfWeek())->sum('points_awarded');
        $level = intdiv($points, 100) + 1;

        return ['points' => $points, 'week' => $week, 'level' => $level, 'next_level_at' => $level * 100];
    }
}
