<?php

namespace Webkul\Workspace\Mcp;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Http\Controllers\McpController;

/**
 * Data for Settings → AI Integrations: connections, tools, recent activity and diagnostics.
 */
class Dashboard
{
    public function data($user): array
    {
        $tokens = DB::table('workspace_connections')->where('kind', 'mcp_token')->where('user_id', $user->id)->orderByDesc('id')->get()
            ->map(function ($row) {
                $data = json_decode($row->data ?? '[]', true) ?: [];
                $scopes = $data['scopes'] ?? ['read'];

                return (object) [
                    'id' => $row->id, 'name' => $data['name'] ?? 'AI connector', 'kind' => $data['kind'] ?? (! empty($data['client_id']) ? 'oauth' : 'key'),
                    'access' => in_array('manage', $scopes) ? 'manage' : (in_array('write', $scopes) ? 'write' : 'read'),
                    'last_used_at' => ! empty($data['last_used_at']) ? Carbon::createFromTimestamp($data['last_used_at']) : null,
                    'last_client' => $data['last_client'] ?? null,
                    'active' => ($data['refresh_expires_at'] ?? $data['expires_at'] ?? 0) > time(),
                    'created_at' => Carbon::parse($row->created_at),
                ];
            });

        $calls = DB::table('workspace_mcp_calls')->where('user_id', $user->id);
        $since = now()->subDays(7);
        $server = app(Server::class);

        return [
            'mcpUrl' => url('/mcp'),
            'tokens' => $tokens,
            'grantable' => McpController::grantable(),
            'tools' => collect($server->permitted())->groupBy(fn ($tool) => $tool->group),
            'recent' => (clone $calls)->orderByDesc('id')->limit(25)->get(['id', 'client_name', 'tool', 'access', 'status', 'error', 'duration_ms', 'undone_at', 'created_at']),
            'stats' => [
                'ok' => (clone $calls)->where('created_at', '>=', $since)->where('status', 'ok')->count(),
                'failed' => (clone $calls)->where('created_at', '>=', $since)->whereIn('status', ['error', 'denied'])->count(),
                'changes' => (clone $calls)->where('created_at', '>=', $since)->where('status', 'ok')->where('access', '!=', 'read')->count(),
            ],
            'lastCall' => (clone $calls)->max('created_at'),
            'diagnostics' => [
                'Server version' => Server::VERSION,
                'Protected resource metadata' => url('/.well-known/oauth-protected-resource/mcp'),
                'Authorization server metadata' => url('/.well-known/oauth-authorization-server'),
                'Tools available to your role' => count($server->permitted()),
                'Active connections' => $tokens->where('active', true)->count(),
            ],
        ];
    }
}
