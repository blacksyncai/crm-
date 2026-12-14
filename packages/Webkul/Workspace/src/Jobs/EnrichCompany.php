<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;
use Webkul\Workspace\Platform\AssetResolver;

class EnrichCompany implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 75;

    public function __construct(public int $organizationId) {}

    public function backoff(): array
    {
        return [60, 600];
    }

    public function handle(AssetResolver $assets): void
    {
        try {
            $assets->company($this->organizationId);
        } catch (Throwable $e) {
            DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $this->organizationId)->whereNotIn('source', ['manual', 'removed'])->update(['status' => 'unavailable', 'error' => 'Image could not be verified. Initials remain visible.', 'updated_at' => now()]);
            throw $e;
        }
    }
}
