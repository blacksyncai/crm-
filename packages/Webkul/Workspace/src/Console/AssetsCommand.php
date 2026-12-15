<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Platform\AssetSync;

class AssetsCommand extends Command
{
    protected $signature = 'workspace:assets {--limit=40}';

    protected $description = 'Queue missing/stale company images from recorded company websites without copying or guessing personal photos';

    public function handle(AssetSync $sync): int
    {
        $limit = max(1, min(200, (int) $this->option('limit')));
        $ids = DB::table('organizations as o')->leftJoin('workspace_assets as a', fn ($j) => $j->on('a.entity_id', '=', 'o.id')->where('a.entity_type', 'organization'))->leftJoin('workspace_blacksync_fits as f', 'f.organization_id', '=', 'o.id')->leftJoin('workspace_lead_profiles as p', 'p.organization_id', '=', 'o.id')->where(fn ($q) => $q->whereNotNull('f.website')->orWhereNotNull('p.domain')->orWhereNotNull('p.data->website'))->where(fn ($q) => $q->whereNull('a.id')->orWhere(fn ($q) => $q->whereNotIn('a.source', ['manual', 'removed'])->where(fn ($q) => $q->where(fn ($q) => $q->where('a.status', 'queued')->where('a.updated_at', '<', now()->subHour()))->orWhere(fn ($q) => $q->where('a.status', 'unavailable')->where('a.updated_at', '<', now()->subDays(7)))->orWhere(fn ($q) => $q->where('a.status', 'ready')->where('a.updated_at', '<', now()->subDays(30))))))->orderByRaw('a.id is not null')->orderBy('o.id')->limit($limit)->pluck('o.id');
        $count = $sync->queue($ids);
        $this->info('Queued '.$count.' company image refreshes.');

        return self::SUCCESS;
    }
}
