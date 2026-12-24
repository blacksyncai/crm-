<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;
use Webkul\Workspace\Platform\ConnectionAccess;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Repositories\ConnectionRepository;

class SyncNativeAccount implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $connectionId) {}

    public function backoff(): array
    {
        return [60, 300];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('native:'.$this->connectionId))->expireAfter(360)->dontRelease()];
    }

    public function handle(NativeClient $client): void
    {
        $connection = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'native')->find($this->connectionId);
        if (! $connection || ! ($connection->data['enabled'] ?? true)) {
            return;
        }$connection->update(['status' => 'syncing']);
        try {
            app(ConnectionAccess::class)->assertActive($connection);
            $client->sync($connection);
        } catch (Throwable $e) {
            $connection->refresh();
            if ($connection->status === 'disconnected' || ($connection->data['enabled'] ?? true) !== true) {
                return;
            }
            $connection->update(['status' => $connection->status === 'auth_expired' ? 'auth_expired' : 'error', 'data' => array_merge($connection->data ?? [], ['last_error' => 'Sync failed. Reconnect if access expired; existing data is preserved.', 'last_attempt_at' => now()->toIso8601String()])]);
            throw $e;
        }
    }
}
