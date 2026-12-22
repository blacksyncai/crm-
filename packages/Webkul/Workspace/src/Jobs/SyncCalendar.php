<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;
use Webkul\Workspace\Platform\ConnectionAccess;
use Webkul\Workspace\Platform\GoogleCalendar;
use Webkul\Workspace\Platform\IntegrationException;
use Webkul\Workspace\Repositories\ConnectionRepository;

class SyncCalendar implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    public function __construct(public int $connectionId) {}

    public function backoff(): array
    {
        return [60, 300];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('calendar:'.$this->connectionId))->expireAfter(240)->dontRelease()];
    }

    public function handle(GoogleCalendar $calendar): void
    {
        $account = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'calendar')->find($this->connectionId);
        if (! $account) {
            return;
        }$account->update(['status' => 'syncing']);
        try {
            app(ConnectionAccess::class)->assertActive($account);
            $calendar->sync($account);
        } catch (Throwable $e) {
            $account->refresh()->update(['status' => 'error', 'data' => array_merge($account->data ?? [], ['last_error' => ($e instanceof IntegrationException ? $e->getMessage() : 'Calendar sync failed.').' Meetings already synced are kept.', 'last_attempt_at' => now()->toIso8601String()])]);
            throw $e;
        }
    }
}
