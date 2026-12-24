<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Jobs\SyncDriveSource;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Platform\DriveSync;

class DriveCommand extends Command
{
    protected $signature = 'workspace:drive';

    protected $description = 'Queue a sync for every Google Drive list that is due';

    public function handle(): int
    {
        Record::query()->where('kind', DriveSync::KIND)->whereIn('status', ['active', 'error'])
            ->whereNotNull('due_at')->where('due_at', '<=', now())->orderBy('due_at')->limit(50)->get()
            ->each(function (Record $source) {
                // Push the next due time out now, so a slow sync is never queued twice.
                $source->forceFill(['due_at' => now()->addMinutes(20)])->save();
                SyncDriveSource::dispatch($source->id);
            });

        return self::SUCCESS;
    }
}
