<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\Workspace\Platform\BlacksyncCallHistory;

/** Brings one lead's BlackSync AI call history into its file. */
class ImportBlacksyncCalls implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 110;

    public function __construct(public int $organizationId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('blacksync-history:'.$this->organizationId))->expireAfter(180)->dontRelease()];
    }

    public function handle(BlacksyncCallHistory $history): void
    {
        try {
            $history->import($this->organizationId);
        } catch (Throwable $e) {
            // The lead file still works; the next look-up retries after BlacksyncCallHistory::FRESH_HOURS.
            Log::warning('BlackSync call history import failed', ['organization_id' => $this->organizationId, 'error' => $e->getMessage()]);
        }
    }
}
