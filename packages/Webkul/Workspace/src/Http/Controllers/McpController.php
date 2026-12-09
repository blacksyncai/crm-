<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\RecordRepository;

/** Stateless Streamable HTTP MCP, with revocable tokens and OAuth 2.1 / PKCE. */
class McpController extends Controller
{
    public function __construct(protected ConnectionRepository $connections) {}

    public function protectedResource()
    {
        return response()->json(['resource' => url('/mcp'), 'authorization_servers' => [url('/')], 'scopes_supported' => ['read', 'write'], 'bearer_methods_supported' => ['header']]);
    }

    public function metadata()
    {
        return response()->json([
            'issuer' => url('/'), 'authorization_endpoint' => url('/workspace-mcp/oauth/authorize'), 'token_endpoint' => url('/workspace-mcp/oauth/token'),
            'registration_endpoint' => url('/workspace-mcp/oauth/register'), 'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'], 'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'], 'scopes_supported' => ['read', 'write'],
        ]);
    }

    public function register()
    {
        $data = request()->validate(['client_name' => 'nullable|string|max:100', 'redirect_uris' => 'required|array|min:1|max:10', 'redirect_uris.*' => 'required|url|max:2000']);
        foreach ($data['redirect_uris'] as $uri) {
            $parts = parse_url($uri);
            abort_unless(! isset($parts['fragment']) && ! isset($parts['user']) && (($parts['scheme'] ?? '') === 'https' || (($parts['scheme'] ?? '') === 'http' && in_array($parts['host'] ?? '', ['127.0.0.1', 'localhost', '[::1]']))), 422, 'Use HTTPS callbacks, or HTTP loopback callbacks for local clients.');
        }
        $id = Str::random(40);
        $this->connections->create(['kind' => 'oauth_client', 'provider' => 'mcp', 'address' => $id, 'credentials' => [], 'data' => ['name' => $data['client_name'] ?? 'AI connector', 'redirect_uris' => $data['redirect_uris']]]);

        return response()->json(['client_id' => $id, 'client_name' => $data['client_name'] ?? 'AI connector', 'redirect_uris' => $data['redirect_uris'], 'token_endpoint_auth_method' => 'none', 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code']], 201);
    }

    protected function authorization()
    {
        request()->validate(['client_id' => 'required|string|max:100', 'redirect_uri' => 'required|url|max:2000', 'response_type' => 'required|in:code', 'code_challenge' => 'required|regex:/^[A-Za-z0-9_-]{43}$/', 'code_challenge_method' => 'required|in:S256', 'state' => 'nullable|string|max:2000', 'scope' => 'nullable|string|max:100', 'resource' => 'nullable|url']);
        abort_unless(bouncer()->hasPermission('workspace'), 403);
        $client = $this->connections->getModel()->newQuery()->where('kind', 'oauth_client')->where('address', request('client_id'))->firstOrFail();
        abort_unless(in_array(request('redirect_uri'), $client->data['redirect_uris'] ?? [], true), 400, 'Unregistered redirect URI.');
        abort_if(request('resource') && request('resource') !== url('/mcp'), 400, 'Invalid resource.');
        $scopes = array_values(array_unique(array_merge(['read'], array_filter(explode(' ', request('scope', 'read'))))));
        abort_unless(! array_diff($scopes, ['read', 'write']), 400, 'Unsupported scope.');
        if (in_array('write', $scopes)) {
            abort_unless(bouncer()->hasPermission('workspace.edit'), 403);
        }

        return [$client, $scopes];
    }

    public function authorizeView()
    {
        [$client, $scopes] = $this->authorization();

        return view('workspace::settings.mcp-consent', compact('client', 'scopes'));
    }

    public function authorizeAccept()
    {
        [$client, $scopes] = $this->authorization();
        $query = ['state' => request('state')];
        if (request('decision') !== 'allow') {
            $query['error'] = 'access_denied';
        } else {
            $code = Str::random(64);
            Cache::put('mcp-code:'.hash('sha256', $code), [
                'user_id' => $this->currentUser()->id, 'client_id' => $client->address, 'redirect_uri' => request('redirect_uri'),
                'challenge' => request('code_challenge'), 'scopes' => $scopes, 'name' => $client->data['name'],
            ], 300);
            $query['code'] = $code;
        }

        return redirect()->away(request('redirect_uri').(str_contains(request('redirect_uri'), '?') ? '&' : '?').http_build_query($query));
    }

    protected function issue(int $userId, array $scopes, string $name, $existing = null, int $lifetime = 3600, ?string $clientId = null): array
    {
        $id = $existing?->address ?? Str::lower(Str::random(20));
        $secret = Str::random(64);
        $refresh = Str::random(64);
        $values = ['kind' => 'mcp_token', 'user_id' => $userId, 'provider' => 'mcp', 'address' => $id, 'credentials' => ['token_hash' => hash('sha256', $secret), 'refresh_hash' => hash('sha256', $refresh)], 'data' => ['client_id' => $clientId ?? $existing?->data['client_id'] ?? null, 'scopes' => $scopes, 'name' => $name, 'expires_at' => time() + $lifetime, 'refresh_expires_at' => time() + 30 * 86400], 'status' => 'connected'];
        if ($existing) {
            $existing->fill($values)->save();
        } else {
            $this->connections->create($values);
        }

        return ['access_token' => 'bsmcp_'.$id.'_'.$secret, 'refresh_token' => 'bsrefresh_'.$id.'_'.$refresh, 'token_type' => 'Bearer', 'expires_in' => $lifetime, 'scope' => implode(' ', $scopes)];
    }

    protected function findToken(string $token, bool $refresh = false)
    {
        if (! preg_match('/^'.($refresh ? 'bsrefresh' : 'bsmcp').'_([a-z0-9]{20})_([A-Za-z0-9]{64})$/', $token, $match)) {
            return null;
        }
        $record = $this->connections->getModel()->newQuery()->where('kind', 'mcp_token')->where('address', $match[1])->first();
        $key = $refresh ? 'refresh_hash' : 'token_hash';
        $expires = $refresh ? 'refresh_expires_at' : 'expires_at';
        if (! $record || ($record->data[$expires] ?? 0) < time() || ! hash_equals($record->credentials[$key] ?? '', hash('sha256', $match[2]))) {
            return null;
        }

        return $record;
    }

    public function token()
    {
        if (request('grant_type') === 'refresh_token') {
            $record = $this->findToken((string) request('refresh_token'), true);
            if (! $record || empty($record->data['client_id']) || $record->data['client_id'] !== request('client_id')) {
                return response()->json(['error' => 'invalid_grant'], 400);
            }
            $result = $this->issue($record->user_id, $record->data['scopes'], $record->data['name'], $record);
        } else {
            request()->validate(['grant_type' => 'required|in:authorization_code', 'code' => 'required|string|max:100', 'client_id' => 'required|string', 'redirect_uri' => 'required|string', 'code_verifier' => 'required|regex:/^[A-Za-z0-9._~-]{43,128}$/']);
            $code = Cache::pull('mcp-code:'.hash('sha256', request('code')));
            $challenge = rtrim(strtr(base64_encode(hash('sha256', request('code_verifier'), true)), '+/', '-_'), '=');
            if (! $code || $code['client_id'] !== request('client_id') || $code['redirect_uri'] !== request('redirect_uri') || ! hash_equals($code['challenge'], $challenge)) {
                return response()->json(['error' => 'invalid_grant'], 400);
            }
            $result = $this->issue($code['user_id'], $code['scopes'], $code['name'], null, 3600, $code['client_id']);
        }

        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    public function createKey()
    {
        $data = request()->validate(['name' => 'required|string|max:100', 'write' => 'nullable|boolean']);
        $scopes = ['read'];
        if (request()->boolean('write')) {
            abort_unless(bouncer()->hasPermission('workspace.edit'), 403);
            $scopes[] = 'write';
        }
        $key = $this->issue($this->currentUser()->id, $scopes, $data['name'], null, 90 * 86400);
        session()->flash('mcp_new_key', $key['access_token']);

        return response()->json(['message' => 'Key created. Copy it from this page after it reloads.']);
    }

    public function revoke(int $id)
    {
        $this->connections->getModel()->newQuery()->where('kind', 'mcp_token')->where('user_id', $this->currentUser()->id)->findOrFail($id)->delete();

        return response()->json(['message' => 'Access revoked.']);
    }

    public function index()
    {
        return view('workspace::settings.mcp', ['tokens' => $this->connections->getModel()->newQuery()->where('kind', 'mcp_token')->where('user_id', $this->currentUser()->id)->latest()->get()]);
    }

    protected function tools(bool $write): array
    {
        $list = [
            ['search_leads', 'Search companies and their contacts inside your CRM data scope.', ['query' => ['type' => 'string']], []],
            ['get_lead', 'Get contacts, opportunities, notes and tasks for one visible company.', ['lead_id' => ['type' => 'integer']], ['lead_id']],
            ['list_opportunities', 'List visible deals and their current pipeline stages.', [], []],
            ['list_tickets', 'List client tickets attached to visible companies.', [], []],
        ];
        if ($write) {
            $list[] = ['add_note', 'Add a note to a visible company.', ['lead_id' => ['type' => 'integer'], 'body' => ['type' => 'string']], ['lead_id', 'body']];
            $list[] = ['create_task', 'Create an internal follow-up task; does not contact anyone.', ['lead_id' => ['type' => 'integer'], 'title' => ['type' => 'string'], 'due_at' => ['type' => 'string']], ['lead_id', 'title']];
            $list[] = ['create_ticket', 'Create a client ticket attached to a visible company.', ['lead_id' => ['type' => 'integer'], 'title' => ['type' => 'string'], 'body' => ['type' => 'string']], ['lead_id', 'title']];
        }

        return array_map(fn ($tool) => ['name' => $tool[0], 'description' => $tool[1], 'inputSchema' => ['type' => 'object', 'properties' => (object) $tool[2], 'required' => $tool[3], 'additionalProperties' => false]], $list);
    }

    public function handle()
    {
        $token = $this->findToken((string) request()->bearerToken());
        if (! $token) {
            return response()->json(['error' => 'unauthorized'], 401)->header('WWW-Authenticate', 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource').'"');
        }
        $user = UserProxy::modelClass()::query()->where('status', 1)->find($token->user_id);
        abort_unless($user, 401);
        auth()->guard('user')->setUser($user);
        abort_unless(bouncer()->hasPermission('workspace'), 403);
        $id = request('id');
        if (str_starts_with((string) request('method'), 'notifications/')) {
            return response('', 202);
        }
        $write = in_array('write', $token->data['scopes'] ?? []) && bouncer()->hasPermission('workspace.edit');
        $method = request('method');
        try {
            $result = match ($method) {
                'initialize' => ['protocolVersion' => in_array(request('params.protocolVersion'), ['2025-03-26', '2025-06-18', '2025-11-25']) ? request('params.protocolVersion') : '2025-03-26', 'capabilities' => ['tools' => (object) []], 'serverInfo' => ['name' => 'BlackSync CRM', 'version' => '1.0.0']],
                'ping' => (object) [],
                'tools/list' => ['tools' => $this->tools($write)],
                'tools/call' => $this->callTool((string) request('params.name'), request('params.arguments', []), $write),
                default => null,
            };
            if ($result === null) {
                return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'Method not found']]);
            }

            return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['isError' => true, 'content' => [['type' => 'text', 'text' => 'The request could not be completed. Check record access and required fields.']]]]);
        }
    }

    protected function callTool(string $name, array $args, bool $write): array
    {
        abort_unless(in_array($name, array_column($this->tools($write), 'name')), 403);
        $organizations = $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery());
        if ($name === 'search_leads') {
            $query = mb_substr((string) ($args['query'] ?? ''), 0, 255);
            $data = $organizations->where('name', 'like', '%'.$query.'%')->orderBy('name')->limit(50)->get(['id', 'name', 'user_id']);
        } elseif ($name === 'list_opportunities') {
            $data = $this->scopeOwned(app(LeadRepository::class)->getModel()->newQuery())->with(['stage', 'pipeline'])->latest()->limit(50)->get();
        } elseif ($name === 'list_tickets') {
            $data = app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'ticket')->whereIn('organization_id', $organizations->select('id'))->latest()->limit(50)->get();
        } else {
            $organization = $organizations->with('persons')->findOrFail((int) ($args['lead_id'] ?? 0));
            if ($name === 'get_lead') {
                $view = app(LeadController::class)->view($organization->id)->getData();
                $data = ['id' => $organization->id, 'name' => $organization->name, 'contacts' => $organization->persons, 'opportunities' => $view['opportunities'], 'tasks' => $view['tasks'], 'recent_activity' => $view['timeline']->take(50)->values()];
            } elseif ($name === 'create_ticket') {
                $input = validator($args, ['title' => 'required|string|max:255', 'body' => 'nullable|string|max:40000'])->validate();
                $data = app(RecordRepository::class)->create(['kind' => 'ticket', 'organization_id' => $organization->id, 'title' => $input['title'], 'user_id' => $this->currentUser()->id, 'status' => 'open', 'data' => ['body' => $input['body'] ?? '']]);
            } else {
                $note = $name === 'add_note';
                $input = validator($args, ['body' => $note ? 'required|string|max:40000' : 'nullable|string|max:40000', 'title' => $note ? 'nullable|string|max:255' : 'required|string|max:255', 'due_at' => 'nullable|date'])->validate();
                $at = ! empty($input['due_at']) ? Carbon::parse($input['due_at']) : now();
                $data = app(ActivityRepository::class)->create(['type' => $note ? 'note' : 'lunch', 'title' => $input['title'] ?? 'AI connector note', 'comment' => $input['body'] ?? null, 'user_id' => $this->currentUser()->id, 'is_done' => $note ? 1 : 0, 'schedule_from' => $note ? null : $at, 'schedule_to' => $note ? null : $at->copy()->addMinutes(30)]);
                if ($person = $organization->persons->first()) {
                    $data->persons()->attach($person->id);
                }
                DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organization->id, 'activity_id' => $data->id]);
            }
        }

        return ['content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]]];
    }
}
