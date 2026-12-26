<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Stripe\Exception\AuthenticationException;
use Throwable;
use Webkul\Workspace\Platform\BillingService;
use Webkul\Workspace\Platform\ConnectionAccess;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Platform\SquareBilling;
use Webkul\Workspace\Repositories\ConnectionRepository;

class SyncBilling implements ShouldQueue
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
        return [(new WithoutOverlapping('billing:'.$this->connectionId))->expireAfter(240)->dontRelease()];
    }

    public function handle(BillingService $billing): void
    {
        $c = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'billing')->find($this->connectionId);
        if (! $c || ! ($c->data['enabled'] ?? false)) {
            return;
        }
        $state = $c->data ?? [];
        $state['last_attempt_at'] = now()->toIso8601String();
        $c->update(['status' => 'syncing', 'data' => $state]);
        if ($c->provider === 'square') {
            try {
                app(ConnectionAccess::class)->assertActive($c);
                app(SquareBilling::class)->sync($c->refresh());
            } catch (Throwable $e) {
                report($e);
                $state['last_error'] = $e instanceof \RuntimeException ? $e->getMessage() : 'Square sync failed. It will try again.';
                $c->update(['status' => 'error', 'data' => $state]);
            }

            return;
        }
        try {
            app(ConnectionAccess::class)->assertActive($c);
            $client = $billing->client($c);
            $topics = ['customers', 'subscriptions', 'charges', 'invoices', 'products', 'prices'];
            $topic = $state['sync_topic'] ?? 'customers';
            $params = ['limit' => 100];
            if (! empty($state['cursor'])) {
                $params['starting_after'] = $state['cursor'];
            }if ($topic === 'subscriptions') {
                $params['status'] = 'all';
            }
            $page = $client->$topic->all($params)->toArray();
            foreach ($page['data'] ?? [] as $record) {
                match ($topic) {
                    'customers' => $billing->customer($c, $record),'subscriptions' => $billing->subscription($c, $record),'charges' => $billing->charge($c, $record),default => app(NativeClient::class)->store($c, $topic, $record['id'], $record)
                };
            }
            if ($page['has_more'] ?? false) {
                $state['cursor'] = end($page['data'])['id'];
                $state['sync_topic'] = $topic;
            } else {
                $index = array_search($topic, $topics);
                unset($state['cursor']);
                if ($index < count($topics) - 1) {
                    $state['sync_topic'] = $topics[$index + 1];
                } else {
                    unset($state['sync_topic']);
                    $state['initial_sync_complete'] = true;
                    $state['last_error'] = null;
                    $c->synced_at = now();
                }
            }
            $c->data = $state;
            $c->status = isset($state['sync_topic']) ? 'queued' : 'connected';
            $c->save();
            if (isset($state['sync_topic'])) {
                self::dispatch($c->id)->delay(now()->addSeconds(2))->afterCommit();
            }
        } catch (Throwable $e) {
            $state['last_error'] = 'Stripe sync failed. Check restricted-key read permissions and connection access; existing data remains intact.';
            $c->update(['status' => $e instanceof AuthenticationException ? 'auth_expired' : 'error', 'data' => $state]);
            throw $e;
        }
    }
}
