<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Platform\AssetResolver;

/** Only an explicit photo URL from an authorized source record; never an email/name lookup. */
class EnrichContactPhoto implements ShouldBeEncrypted, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 30;

    public int $uniqueFor = 1800;

    public function __construct(public int $personId, public string $photoUrl)
    {
        $this->onQueue('enrichment');
    }

    public function uniqueId(): string
    {
        return 'contact-photo:'.$this->personId;
    }

    public function handle(AssetResolver $resolver): void
    {
        $existing = DB::table('workspace_assets')->where('entity_type', 'person')->where('entity_id', $this->personId)->first();
        if ($existing && in_array($existing->source, ['manual', 'removed'])) {
            return;
        }
        [$bytes] = $resolver->download($this->photoUrl);
        $asset = $resolver->store($bytes);
        DB::transaction(function () use ($asset) {
            $current = DB::table('workspace_assets')->where('entity_type', 'person')->where('entity_id', $this->personId)->lockForUpdate()->first();
            if ($current && in_array($current->source, ['manual', 'removed'])) {
                return;
            }
            DB::table('workspace_assets')->updateOrInsert(['entity_type' => 'person', 'entity_id' => $this->personId], $asset + ['source' => 'provider_photo', 'status' => 'ready', 'source_url' => null, 'error' => null, 'resolved_at' => now(), 'created_at' => $current?->created_at ?? now(), 'updated_at' => now()]);
        });
    }
}
