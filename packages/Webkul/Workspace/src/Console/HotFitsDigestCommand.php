<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Notifications\Notifier;

/**
 * One notification a day per owner listing the companies that became a hot BlackSync fit, instead of one alert each.
 */
class HotFitsDigestCommand extends Command
{
    protected $signature = 'workspace:hot-fits-digest';

    protected $description = 'Send each owner one daily digest of companies that became a hot BlackSync fit.';

    public function handle(Notifier $notifier): int
    {
        $rows = DB::table('workspace_blacksync_fits as fits')
            ->join('organizations', 'organizations.id', '=', 'fits.organization_id')
            ->where('fits.fit', 'hot')->whereNotNull('fits.hot_at')->whereNull('fits.hot_digested_at')->whereNotNull('organizations.user_id')
            ->orderByDesc('fits.score')
            ->get(['fits.organization_id', 'fits.score', 'organizations.name', 'organizations.user_id']);

        foreach ($rows->groupBy('user_id') as $userId => $fits) {
            $count = $fits->count();
            $top = $fits->take(5)->map(fn ($f) => $f->name.' ('.$f->score.')')->implode(', ');
            $notifier->send((int) $userId, 'blacksync_hot', [
                'headline' => $count === 1 ? '1 new hot BlackSync fit' : $count.' new hot BlackSync fits',
                'names' => $top.($count > 5 ? ' and '.($count - 5).' more.' : '.'),
            ], route('admin.workspace.blacksync.index', ['fit' => 'hot']), 0);
            DB::table('workspace_blacksync_fits')->whereIn('organization_id', $fits->pluck('organization_id'))->update(['hot_digested_at' => now()]);
        }
        $this->info('Hot fit digests sent to '.$rows->groupBy('user_id')->count().' owners.');

        return self::SUCCESS;
    }
}
