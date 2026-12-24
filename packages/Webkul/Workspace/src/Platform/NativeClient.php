<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Repositories\ConnectionRepository;

class NativeClient
{
    public const BASE = 'https://blacksync.si';

    public const READ = ['get_started', 'list_agents', 'get_agent', 'list_campaigns', 'get_campaign', 'list_calls', 'get_call', 'get_analytics', 'list_phone_numbers', 'list_contacts', 'get_contact', 'list_meetings', 'search'];

    public const WRITE = ['start_campaign', 'pause_campaign', 'bulk_update_contacts', 'add_contacts'];

    public function token(Connection $connection): string
    {
        $token = DB::transaction(function () use ($connection) {
            $locked = app(ConnectionRepository::class)->getModel()->newQuery()->lockForUpdate()->findOrFail($connection->id);
            $c = $locked->credentials;
            if (($c['expires_at'] ?? 0) > time() + 60) {
                return $c['access_token'];
            }
            $response = Http::asForm()->timeout(25)->post(self::BASE.'/api/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $c['refresh_token'] ?? '', 'client_id' => $c['client_id'] ?? '', 'resource' => self::BASE.'/api/mcp']);
            if (! $response->successful() || ! $response->json('access_token')) {
                // A connection the user disconnected stays disconnected.
                if ($locked->status !== 'disconnected') {
                    $locked->update(['status' => 'auth_expired']);
                }

                return null;
            }
            $locked->credentials = array_merge($c, $response->json(), ['expires_at' => time() + (int) $response->json('expires_in', 3600)]);
            $locked->save();

            return $locked->credentials['access_token'];
        });
        if ($token === null) {
            throw new NativeAuthException('BlackSync authorization expired. Reconnect this account.');
        }

        return $token;
    }

    public function call(Connection $connection, string $tool, array $args = [], bool $write = false): array
    {
        app(ConnectionAccess::class)->assertActive($connection);
        if (! in_array($tool, self::READ) && ! ($write && in_array($tool, self::WRITE))) {
            throw new IntegrationException('This native action is not authorized.');
        }
        if (($connection->data['enabled'] ?? true) !== true) {
            throw new IntegrationException('Connection disabled.');
        }
        $response = Http::withToken($this->token($connection))->acceptJson()->withHeaders(['MCP-Protocol-Version' => '2025-06-18'])->timeout(35)->post(self::BASE.'/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $args]]);
        if (! $response->successful()) {
            $connection->update(['status' => in_array($response->status(), [401, 403]) ? 'auth_expired' : 'error']);
            $exception = in_array($response->status(), [401, 403]) ? NativeAuthException::class : IntegrationException::class;
            throw new $exception('BlackSync refused the request (HTTP '.$response->status().'). Existing CRM data is preserved.');
        }
        $result = $response->json('result');
        if (! $result || ($result['isError'] ?? false)) {
            throw new IntegrationException('BlackSync could not complete the action. Review account permissions and state in BlackSync.si before retrying.');
        }
        $data = $result['structuredContent'] ?? null;
        if (! $data) {
            foreach ($result['content'] ?? [] as $part) {
                if (($part['type'] ?? '') === 'text') {
                    $parsed = json_decode($part['text'] ?? '', true);
                    if (is_array($parsed)) {
                        $data = $parsed;
                        break;
                    }
                }
            }
        }
        if (! is_array($data)) {
            throw new IntegrationException('BlackSync returned an unexpected response.');
        }

        return $data;
    }

    public function store(Connection $connection, string $kind, string $id, array $payload): void
    {
        DB::table('workspace_native_records')->updateOrInsert(['connection_id' => $connection->id, 'kind' => $kind, 'external_id' => $id], ['payload' => Crypt::encryptString(json_encode($payload)), 'fetched_at' => now()]);
    }

    public function records(Connection $connection, string $kind)
    {
        return DB::table('workspace_native_records')->where('connection_id', $connection->id)->where('kind', $kind)->orderByDesc('fetched_at')->get()->map(function ($row) {
            $row->data = json_decode(Crypt::decryptString($row->payload), true);
            unset($row->payload);

            return $row;
        });
    }

    public function sync(Connection $connection): void
    {
        $overview = $this->call($connection, 'get_started');
        $account = $overview['account'] ?? [];
        if (empty($account['id']) || ($connection->data['account_id'] ?? $account['id']) !== $account['id']) {
            throw new IntegrationException('Authorized BlackSync account changed. Reconnect and review the account binding.');
        }
        $data = $connection->data ?? [];
        $data['account_id'] = $account['id'];
        $data['account_name'] = $account['name'] ?? 'BlackSync account';
        $data['last_attempt_at'] = now()->toIso8601String();
        $connection->data = $data;
        $connection->save();
        $this->store($connection, 'overview', 'account', $overview);
        foreach (['agents' => 'list_agents', 'campaigns' => 'list_campaigns', 'calls' => 'list_calls', 'numbers' => 'list_phone_numbers', 'analytics' => 'get_analytics', 'meetings' => 'list_meetings'] as $kind => $tool) {
            $result = $this->call($connection, $tool, in_array($kind, ['campaigns', 'calls', 'meetings']) ? ['limit' => 100] : ($kind === 'analytics' ? ['days' => 30] : []));
            $rows = $result[$kind] ?? ($kind === 'numbers' ? ($result['numbers'] ?? $result['phone_numbers'] ?? []) : null);
            if (is_array($rows) && array_is_list($rows)) {
                foreach ($rows as $row) {
                    if (is_array($row) && isset($row['id'])) {
                        $this->store($connection, $kind, (string) $row['id'], $row);
                    }
                }
            } else {
                $this->store($connection, $kind, 'summary', $result);
            }
            if ($kind === 'calls') {
                $data['call_history_total'] = $result['total'] ?? count($rows ?? []);
                $data['call_history_coverage'] = 'Recent 100 calls plus verified webhook events; older history is not implied.';
            }
        }
        $data['last_error'] = null;
        $connection->update(['data' => $data, 'status' => 'connected', 'synced_at' => now()]);
    }
}
