<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Jobs\EnrichCompany;

class AssetSync
{
    public function queue(iterable $ids, bool $force = false): int
    {
        $count = 0;
        foreach ($ids as $id) {
            $queued = DB::transaction(function () use ($id, $force) {
                $row = DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $id)->lockForUpdate()->first();
                if ($row && $row->status === 'queued' && Carbon::parse($row->updated_at)->gt(now()->subHour())) {
                    return false;
                }
                if ($row && (in_array($row->source, ['manual', 'removed']) || (! $force && Carbon::parse($row->updated_at)->gt(now()->subDays($row->content ? 30 : 7))))) {
                    return false;
                }
                DB::table('workspace_assets')->updateOrInsert(['entity_type' => 'organization', 'entity_id' => $id], ['status' => 'queued', 'source' => $row?->source ?? 'website', 'created_at' => $row?->created_at ?? now(), 'updated_at' => now()]);
                EnrichCompany::dispatch((int) $id)->afterCommit();

                return true;
            });
            $count += $queued ? 1 : 0;
        }

        return $count;
    }
}
