<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;
use Webkul\Workspace\Platform\AssetResolver;

class EnrichCompany implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $uniqueFor = 1800;

    public int $timeout = 75;

    public function __construct(public int $organizationId)
    {
        $this->onQueue('enrichment');
    }

    public function uniqueId(): string
    {
        return 'company:'.$this->organizationId;
    }

    public function backoff(): array
    {
        return [60, 600];
    }

    public function handle(AssetResolver $assets): void
    {
        try {
            $assets->company($this->organizationId);
        } catch (Throwable $e) {
            $existing = DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $this->organizationId)->first();
            DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $this->organizationId)->whereNotIn('source', ['manual', 'removed'])->update(['status' => $existing?->content ? 'ready' : 'unavailable', 'error' => 'Image could not be verified. Initials remain visible.', 'updated_at' => now()]);
            throw $e;
        }
    }
}
