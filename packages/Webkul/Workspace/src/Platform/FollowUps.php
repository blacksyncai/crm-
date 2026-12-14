<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Workspace\Services\TaskBoard;

class FollowUps
{
    public function create(string $key, int $organizationId, int $ownerId, string $title, string $comment, $due, string $sourceType, string $sourceId): int
    {
        return DB::transaction(function () use ($key, $organizationId, $ownerId, $title, $comment, $due, $sourceType, $sourceId) {
            DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->firstOrFail();
            if ($id = DB::table('workspace_task_triggers')->where('trigger_key', $key)->value('activity_id')) {
                return $id;
            }
            $task = app(ActivityRepository::class)->create(['type' => TaskBoard::TYPE, 'title' => mb_substr($title, 0, 255), 'comment' => $comment, 'user_id' => $ownerId, 'is_done' => 0, 'schedule_from' => $due, 'schedule_to' => Carbon::parse($due)->addMinutes(30)]);
            DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organizationId, 'activity_id' => $task->id]);
            DB::table('workspace_task_triggers')->insert(['trigger_key' => $key, 'activity_id' => $task->id, 'source_type' => $sourceType, 'source_id' => $sourceId, 'created_at' => now()]);
            app(TaskBoard::class)->state($task);

            return $task->id;
        });
    }
}
