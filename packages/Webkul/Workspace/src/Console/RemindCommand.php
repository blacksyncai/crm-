<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Workspace\Notifications\Notifier;

class RemindCommand extends Command
{
    protected $signature = 'workspace:remind';

    protected $description = 'Remind users of tasks, calls and meetings that are about to be due';

    public function handle(Notifier $notifier): int
    {
        $minutes = max(1, (int) config('workspace.notifications.reminder_minutes', 15));

        $activities = ActivityProxy::modelClass()::query()
            ->whereIn('type', ['call', 'meeting', 'lunch'])
            ->where('is_done', 0)
            ->whereNotNull('user_id')
            ->whereBetween('schedule_from', [now()->subMinutes(5), now()->addMinutes($minutes)])
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('workspace_reminders')
                ->whereColumn('workspace_reminders.activity_id', 'activities.id'))
            ->limit(500)
            ->get();

        foreach ($activities as $activity) {
            DB::table('workspace_reminders')->insertOrIgnore([
                'activity_id' => $activity->id,
                'reminded_at' => now(),
            ]);

            $notifier->send($activity->user_id, 'task_due', [
                'name' => $activity->title ?: trans('workspace::app.types.'.$activity->type),
                'time' => $activity->schedule_from->format('g:ia'),
            ], route('admin.workspace.inbox.index'), null);
        }

        $this->info($activities->count().' reminder(s) sent.');

        return self::SUCCESS;
    }
}
