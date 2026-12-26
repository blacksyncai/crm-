<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Jobs\SyncBilling;
use Webkul\Workspace\Jobs\SyncCalendar;
use Webkul\Workspace\Jobs\SyncNativeAccount;
use Webkul\Workspace\Platform\CalCom;
use Webkul\Workspace\Platform\Calendly;
use Webkul\Workspace\Repositories\ConnectionRepository;

class PlatformSyncCommand extends Command
{
    protected $signature = 'workspace:platform-sync';

    protected $description = 'Queue due verified native, calendar and billing synchronizations';

    public function handle(ConnectionRepository $connections): int
    {
        foreach ($connections->getModel()->newQuery()->whereIn('kind', ['native', 'calendar', 'billing'])->whereNotIn('status', ['disconnected', 'auth_expired'])->where(fn ($q) => $q->where('status', '!=', 'syncing')->orWhere('updated_at', '<', now()->subMinutes(15))->orWhere('updated_at', '>', now()->addMinutes(2)))->get() as $c) {
            if (! ($c->data['enabled'] ?? true)) {
                continue;
            }// A sync time in the future (written in another zone during a time zone move) counts as stale.
            if ($c->synced_at && $c->synced_at->gt(now()->subMinutes($c->kind === 'billing' ? 60 : 5)) && ! $c->synced_at->gt(now()->addMinutes(2)) && $c->status === 'connected') {
                continue;
            }match ($c->kind) {
                'native' => SyncNativeAccount::dispatch($c->id),'calendar' => SyncCalendar::dispatch($c->id),'billing' => SyncBilling::dispatch($c->id)
            };
        }

        // Cal.com accounts connected by API key: new and changed bookings every few minutes.
        foreach ($connections->getModel()->newQuery()->where('kind', 'ingestion')->where('provider', 'cal_com')->where('data->mode', 'api')->whereNotIn('status', ['disconnected', 'auth_expired'])->get() as $c) {
            if (($c->data['enabled'] ?? true) && (! $c->synced_at || $c->synced_at->lt(now()->subMinutes(4)) || $c->synced_at->gt(now()->addMinutes(2)))) {
                rescue(fn () => app(CalCom::class)->sync($c));
            }
        }

        // Calendly accounts connected by token: same rhythm.
        foreach ($connections->getModel()->newQuery()->where('kind', 'ingestion')->where('provider', 'calendly')->where('data->mode', 'api')->whereNotIn('status', ['disconnected', 'auth_expired'])->get() as $c) {
            if (($c->data['enabled'] ?? true) && (! $c->synced_at || $c->synced_at->lt(now()->subMinutes(4)) || $c->synced_at->gt(now()->addMinutes(2)))) {
                rescue(fn () => app(Calendly::class)->sync($c));
            }
        }

        return self::SUCCESS;
    }
}
