<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;
use Webkul\Workspace\Models\SyncRunProxy;
use Webkul\Workspace\Sync\SyncManager;

class RunSync implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /**
     * Large CRMs can take a while; one attempt, up to two hours.
     */
    public int $timeout = 7200;

    public int $tries = 1;

    /**
     * Imports run on their own queue so a long one never holds up notification emails.
     */
    public function __construct(public int $runId)
    {
        $this->onQueue(config('workspace.sync.queue', 'default'));
    }

    public function handle(SyncManager $manager): void
    {
        $run = SyncRunProxy::modelClass()::query()->find($this->runId);

        if (! $run || ! in_array($run->status, ['queued', 'running'])) {
            return;
        }

        $manager->execute($run);
    }

    /**
     * The worker gave up on the job (timeout or crash).
     */
    public function failed(Throwable $exception): void
    {
        $run = SyncRunProxy::modelClass()::query()->find($this->runId);

        if ($run && in_array($run->status, ['queued', 'running'])) {
            app(SyncManager::class)->fail($run, $exception);
        }
    }
}
