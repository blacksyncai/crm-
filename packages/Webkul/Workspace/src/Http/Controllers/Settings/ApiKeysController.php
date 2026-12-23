<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Workspace\Http\Controllers\McpController;
use Webkul\Workspace\Http\Middleware\BlacksyncApiToken;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * Settings → API: one place for the CRM's API keys, base URLs and docs. REST keys are the same keys the MCP server
 * and /api/v1 read; BlackSync app tokens are the ones /api/blacksync/v1 reads. Secrets are shown once.
 */
class ApiKeysController extends Controller
{
    public const REST_LIFETIME = 365 * 86400;

    public function __construct(protected ConnectionRepository $connections) {}

    public function index()
    {
        $user = auth()->guard('user')->user();
        $rest = DB::table('workspace_connections')->where('kind', 'mcp_token')->where('user_id', $user->id)->orderByDesc('id')->get()
            ->map(function ($row) {
                $data = json_decode($row->data ?? '[]', true) ?: [];
                if (! empty($data['client_id'])) {
                    return null;
                }
                $scopes = $data['scopes'] ?? ['read'];

                return (object) ['id' => $row->id, 'name' => $data['name'] ?? 'API key', 'access' => in_array('write', $scopes) ? 'Read and write' : 'Read only',
                    'last_used_at' => ! empty($data['last_used_at']) ? Carbon::createFromTimestamp($data['last_used_at']) : null,
                    'expires_at' => ! empty($data['expires_at']) ? Carbon::createFromTimestamp($data['expires_at']) : null, 'created_at' => Carbon::parse($row->created_at)];
            })->filter()->values();
        $blacksync = DB::table('workspace_connections')->where('kind', BlacksyncApiToken::KIND)->orderByDesc('id')->get()->map(function ($row) {
            $data = json_decode($row->data ?? '[]', true) ?: [];

            return (object) ['id' => $row->id, 'name' => $data['name'] ?? 'BlackSync app', 'user_id' => $row->user_id,
                'last_used_at' => ! empty($data['last_used_at']) ? Carbon::createFromTimestamp($data['last_used_at']) : null, 'created_at' => Carbon::parse($row->created_at)];
        });
        $base = app(Tenancy::class)->base();

        return view('workspace::settings.api', [
            'rest' => $rest, 'blacksync' => $blacksync, 'canWrite' => bouncer()->hasPermission('workspace.edit'),
            'restBase' => $base.'/api/v1', 'blacksyncBase' => url('/api/blacksync/v1'), 'mcpUrl' => $base.'/mcp',
            'owners' => DB::table('users')->whereIn('id', $blacksync->pluck('user_id')->filter())->pluck('name', 'id'),
        ]);
    }

    public function store()
    {
        $data = request()->validate(['type' => 'required|in:rest,blacksync', 'name' => 'required|string|max:100', 'access' => 'nullable|in:read,write']);
        $user = auth()->guard('user')->user();
        if ($data['type'] === 'blacksync') {
            abort_unless(bouncer()->hasPermission('workspace.edit'), 403, 'Your role can\'t create app connections.');
            $id = Str::lower(Str::random(20));
            $secret = Str::random(64);
            $this->connections->create(['kind' => BlacksyncApiToken::KIND, 'provider' => 'blacksync_ai', 'address' => $id, 'user_id' => $user->id, 'status' => 'connected',
                'credentials' => ['token_hash' => hash('sha256', $secret)], 'data' => ['name' => trim($data['name']), 'last_used_at' => null]]);

            return redirect()->route('admin.workspace.api.index')->with('api_new_key', ['type' => 'blacksync', 'key' => 'bsc_'.BlacksyncApiToken::workspaceKey().'_'.$id.'_'.$secret]);
        }
        $write = ($data['access'] ?? 'read') === 'write';
        abort_if($write && ! bouncer()->hasPermission('workspace.edit'), 403, 'Your role allows read-only keys.');
        $key = app(McpController::class)->issue($user->id, $write ? ['read', 'write'] : ['read'], trim($data['name']), null, self::REST_LIFETIME);

        return redirect()->route('admin.workspace.api.index')->with('api_new_key', ['type' => 'rest', 'key' => $key['access_token']]);
    }

    public function destroy(string $keyKind, int $id)
    {
        $user = auth()->guard('user')->user();
        if ($keyKind === 'blacksync') {
            abort_unless(bouncer()->hasPermission('workspace.edit'), 403);
            $this->connections->getModel()->newQuery()->where('kind', BlacksyncApiToken::KIND)->findOrFail($id)->delete();
        } else {
            $this->connections->getModel()->newQuery()->where('kind', 'mcp_token')->where('user_id', $user->id)->findOrFail($id)->delete();
        }

        return redirect()->route('admin.workspace.api.index')->with('success', 'Key revoked. Anything using it stops working now.');
    }
}
