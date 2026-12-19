<?php

namespace Webkul\Workspace\Tenancy;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class ProvisionTenant implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 900;

    /** How long one setup may hold the lock; a worker that dies mid-setup blocks retries for at most this long. */
    public const LOCK_SECONDS = 300;

    /** Keep retrying (a redeploy can kill the worker mid-setup) rather than giving up after a fixed count. */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function __construct(public int $tenantId)
    {
        $this->onQueue('tenants');
    }

    public function handle(Provisioner $provisioner, Tenancy $tenancy): void
    {
        $tenancy->activateMain();
        $tenant = $tenancy->central()->table('workspace_tenants')->find($this->tenantId);
        if (! $tenant || $tenant->ready_at) {
            return;
        }
        // One setup at a time per workspace, even if the queue hands the job out twice.
        $lock = Cache::lock('workspace-provision-v2:'.$tenant->id, self::LOCK_SECONDS);
        if (! $lock->get()) {
            $this->release(20);

            return;
        }
        try {
            $provisioner->provision($tenant);
        } finally {
            $lock->release();
        }
    }

    /** Out of retries: show the failure instead of leaving the workspace "provisioning" forever. */
    public function failed(?Throwable $exception): void
    {
        $tenancy = app(Tenancy::class);
        $tenancy->activateMain();
        $tenancy->central()->table('workspace_tenants')->where('id', $this->tenantId)->whereNull('ready_at')->where('status', 'provisioning')
            ->update(['status' => 'failed', 'error' => Str::limit($exception?->getMessage() ?: 'Setup did not finish.', 1000), 'updated_at' => now()]);
    }
}
