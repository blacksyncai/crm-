<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Jobs\ProcessExternalEvent;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\ExternalEventRepository;

class EventInbox
{
    public function receive(Connection $connection, string $externalId, string $type, array $payload, $receivedAt = null)
    {
        return DB::transaction(function () use ($connection, $externalId, $type, $payload, $receivedAt) {
            DB::table('workspace_connections')->where('id', $connection->id)->lockForUpdate()->firstOrFail();
            $events = app(ExternalEventRepository::class)->getModel()->newQuery();
            $hash = hash('sha256', json_encode($payload));
            $existing = (clone $events)->where('connection_id', $connection->id)->where('external_id', $externalId)->first();
            if ($existing) {
                abort_unless(hash_equals($existing->payload_hash, $hash), 409, 'Event identity was reused with different content.');

                return $existing;
            }
            $event = $events->create(['connection_id' => $connection->id, 'external_id' => $externalId, 'event_type' => $type, 'payload' => $payload, 'payload_hash' => $hash, 'received_at' => $receivedAt ?? now(), 'available_at' => now(), 'status' => 'queued']);
            ProcessExternalEvent::dispatch($event->id)->afterCommit();

            return $event;
        });
    }

    public function process(int $id): void
    {
        DB::transaction(function () use ($id) {
            $event = app(ExternalEventRepository::class)->getModel()->newQuery()->lockForUpdate()->findOrFail($id);
            if ($event->status === 'processed') {
                return;
            }
            $connection = app(ConnectionRepository::class)->findOrFail($event->connection_id);
            if (($connection->data['enabled'] ?? true) !== true) {
                throw new \RuntimeException('Connection disabled.');
            }
            if (! DB::table('users')->where('id', $connection->user_id)->where('status', 1)->exists()) {
                throw new \RuntimeException('Connection owner is no longer active.');
            }
            app(ConnectionAccess::class)->assertActive($connection, in_array($connection->provider, ['website', 'cal_com', 'calendly']) || ($connection->provider === 'blacksync' && ($connection->data['account_type'] ?? '') === 'internal') ? 'workspace.edit' : 'workspace');
            $event->status = 'processing';
            $event->save();
            $org = match ($connection->provider) {
                'website','cal_com','calendly' => app(LeadIntake::class)->process($connection, $event),
                'blacksync' => app(NativeEvents::class)->process($connection, $event),
                'stripe' => app(BillingService::class)->process($connection, $event),
                default => throw new \RuntimeException('No verified event processor is configured for this provider.')
            };
            $event->update(['status' => 'processed', 'processed_at' => now(), 'error' => null, 'organization_id' => $org]);
            $values = ['data' => array_merge($connection->data ?? [], ['last_event_at' => now()->toIso8601String()])];
            if ($connection->kind === 'ingestion') {
                $values['status'] = 'connected';
                $values['synced_at'] = now();
                $values['data']['last_error'] = null;
            }
            $connection->update($values);
        });
    }
}
