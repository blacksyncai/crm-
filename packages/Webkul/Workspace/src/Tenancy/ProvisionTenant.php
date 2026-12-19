<?php

namespace Webkul\Workspace\Tenancy;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

class ProvisionTenant implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 900;

    public int $tries = 5;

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
        $lock = Cache::lock('workspace-provision:'.$tenant->id, 1200);
        if (! $lock->get()) {
            $this->release(30);

            return;
        }
        try {
            $provisioner->provision($tenant);
        } finally {
            $lock->release();
        }
    }
}
