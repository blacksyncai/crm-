<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Platform\DriveSync;

/** Re-reads one Google Drive list (or folder of lists) and brings the CRM in step with it. */
class SyncDriveSource implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(public int $sourceId, public bool $force = false) {}

    public function backoff(): array
    {
        return [120];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('drive-source:'.$this->sourceId))->expireAfter(960)->dontRelease()];
    }

    public function handle(DriveSync $sync): void
    {
        $source = Record::query()->where('kind', DriveSync::KIND)->find($this->sourceId);
        if (! $source) {
            return;
        }
        $data = $source->data ?? [];
        $data['syncing'] = true;
        $source->forceFill(['data' => $data])->save();
        try {
            $sync->sync($source, $this->force);
        } finally {
            $source->refresh();
            $data = $source->data ?? [];
            unset($data['syncing']);
            $source->forceFill(['data' => $data])->save();
        }
    }
}
