<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Workspace\Models\TaskState;
use Webkul\Workspace\Notifications\EventSubscriber;

/**
 * Sends the "urgent or Admin work" alert for tasks that existed before the alert did. Never alerts a task twice.
 */
class NotifyFlaggedTasksCommand extends Command
{
    protected $signature = 'workspace:notify-flagged-tasks {ids* : Task ids}';

    protected $description = 'Alert assignees about existing urgent or Admin work tasks (once per task).';

    public function handle(EventSubscriber $events): int
    {
        $sent = 0;
        foreach (array_filter(array_map('intval', preg_split('/[\s,]+/', implode(',', $this->argument('ids'))))) as $id) {
            $activity = ActivityProxy::modelClass()::find($id);
            $state = TaskState::query()->where('activity_id', $id)->first();
            $url = route('admin.workspace.tasks.index', ['task' => $id]);
            if (! $activity || ! $state || ! EventSubscriber::isFlagged($state->priority, $state->pipeline_id ? (int) $state->pipeline_id : null)) {
                $this->line("notify-flagged #{$id}: skipped (not an urgent or Admin work task)");

                continue;
            }
            if (DB::table('notifications')->where('action', 'task_flagged')->where('route', $url)->exists()) {
                $this->line("notify-flagged #{$id}: skipped (already alerted)");

                continue;
            }
            $before = DB::table('notifications')->where('action', 'task_flagged')->count();
            $events->sendFlagged($activity, $state);
            $ok = DB::table('notifications')->where('action', 'task_flagged')->count() > $before;
            $sent += $ok ? 1 : 0;
            $this->line("notify-flagged #{$id}: ".($ok ? 'alerted user '.$activity->user_id : 'not sent (done, unassigned or muted)'));
        }
        $this->info("notify-flagged: {$sent} alerts sent.");

        return self::SUCCESS;
    }
}
