<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Webkul\Contact\Models\OrganizationProxy;
use Webkul\Workspace\Ai\OpportunityAgent;

/**
 * Score one company's BlackSync fit in the background.
 */
class AnalyzeFit implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 180;

    public int $tries = 2;

    public function __construct(public int $organizationId, public ?int $userId = null) {}

    public function handle(OpportunityAgent $agent): void
    {
        $organization = OrganizationProxy::modelClass()::query()->find($this->organizationId);

        if ($organization) {
            $agent->analyze($organization, $this->userId);
        }
    }
}
