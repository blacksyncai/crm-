<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Jobs\AnalyzeFit;

class BlacksyncScanCommand extends Command
{
    protected $signature = 'workspace:blacksync-scan
        {--limit= : Companies to analyze this run}
        {--now : Analyze in this process instead of queueing}';

    protected $description = 'Score companies that were never analyzed, or not recently, for BlackSync fit.';

    public function handle(): int
    {
        $limit = (int) ($this->option('limit') ?: config('workspace.blacksync.batch', 25));

        $ids = DB::table('organizations')
            ->leftJoin('workspace_blacksync_fits', 'workspace_blacksync_fits.organization_id', '=', 'organizations.id')
            ->where(fn ($query) => $query->whereNull('workspace_blacksync_fits.analyzed_at')
                ->orWhere('workspace_blacksync_fits.analyzed_at', '<', now()->subDays(config('workspace.blacksync.stale_days', 14))))
            ->orderByRaw('workspace_blacksync_fits.analyzed_at is not null')
            ->orderBy('workspace_blacksync_fits.analyzed_at')
            ->orderByDesc('organizations.updated_at')
            ->limit(max(1, $limit))
            ->pluck('organizations.id');

        foreach ($ids as $id) {
            $this->option('now') ? AnalyzeFit::dispatchSync($id) : AnalyzeFit::dispatch($id);
        }

        $this->info($ids->count().' companies '.($this->option('now') ? 'analyzed' : 'queued').'.');

        return self::SUCCESS;
    }
}
