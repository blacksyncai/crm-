<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Ai\OpportunityAgent;
use Webkul\Workspace\Http\Middleware\ResumeMcpApproval;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Dashboard;
use Webkul\Workspace\Mcp\Server;
use Webkul\Workspace\Models\BlacksyncFitProxy;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Platform\RevenueMetrics;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\WebsiteScanner;
use Webkul\Workspace\Tenancy\Tenancy;

/** Stateless Streamable HTTP MCP, with revocable tokens and OAuth 2.1 / PKCE. */
class McpController extends Controller
{
    /** read: look only. write: routine record changes. manage: deletes, merges, bulk, pipelines, sending and billing actions. */
    public const SCOPES = ['read', 'write', 'manage'];

    public function __construct(protected ConnectionRepository $connections) {}

    /** The most a user's role allows a connection to be granted. */
    public static function grantable(): array
    {
        return bouncer()->hasPermission('workspace.edit') ? self::SCOPES : ['read'];
    }

    public function protectedResource()
    {
        return response()->json(['resource' => url('/mcp'), 'authorization_servers' => [app(Tenancy::class)->base()], 'scopes_supported' => self::SCOPES, 'bearer_methods_supported' => ['header'], 'resource_name' => 'BlackSync CRM', 'resource_documentation' => route('admin.workspace.mcp.index')]);
    }

    public function metadata()
    {
        return response()->json([
            'issuer' => app(Tenancy::class)->base(), 'authorization_endpoint' => route('admin.workspace.mcp.authorize'), 'token_endpoint' => url('/workspace-mcp/oauth/token'),
            'registration_endpoint' => url('/workspace-mcp/oauth/register'), 'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'], 'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'], 'scopes_supported' => self::SCOPES,
            'revocation_endpoint' => url('/workspace-mcp/oauth/revoke'), 'revocation_endpoint_auth_methods_supported' => ['none'],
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
        $requested = array_values(array_unique(array_merge(['read'], array_filter(explode(' ', (string) request('scope', ''))))));
        // Unknown scopes (for example openid) are ignored rather than failing the connection.
        $requested = array_values(array_intersect($requested, self::SCOPES));
        // Offer everything the user's role allows; the consent page lets them narrow it.
        $scopes = request()->filled('scope') && request('scope') !== 'read' ? array_values(array_intersect(self::grantable(), $requested)) : self::grantable();

        return [$client, $scopes ?: ['read']];
    }

    public function authorizeView()
    {
        if (! auth()->guard('user')->check()) {
            session()->put(ResumeMcpApproval::KEY, request()->fullUrl());

            return redirect()->route('admin.session.create');
        }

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
            $scopes = ['read'];
            if (request()->boolean('grant_write') && bouncer()->hasPermission('workspace.edit')) {
                $scopes[] = 'write';
                if (request()->boolean('grant_manage')) {
                    $scopes[] = 'manage';
                }
            }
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
        $values = ['kind' => 'mcp_token', 'user_id' => $userId, 'provider' => 'mcp', 'address' => $id, 'credentials' => ['token_hash' => hash('sha256', $secret), 'refresh_hash' => hash('sha256', $refresh)], 'data' => ['client_id' => $clientId ?? $existing?->data['client_id'] ?? null, 'scopes' => $scopes, 'name' => $name, 'expires_at' => time() + $lifetime, 'refresh_expires_at' => time() + 30 * 86400, 'last_used_at' => $existing?->data['last_used_at'] ?? null, 'last_client' => $existing?->data['last_client'] ?? null, 'kind' => $existing?->data['kind'] ?? ($clientId ? 'oauth' : 'key')], 'status' => 'connected'];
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

    /** RFC 7009 token revocation for clients that disconnect. */
    public function revokeToken()
    {
        $token = (string) request('token');
        $record = $this->findToken($token) ?? $this->findToken($token, true);
        $record?->delete();

        return response()->json([], 200);
    }

    public function createKey()
    {
        $data = request()->validate(['name' => 'required|string|max:100', 'write' => 'nullable|boolean', 'access' => 'nullable|in:read,write,manage']);
        $access = $data['access'] ?? (request()->boolean('write') ? 'write' : 'read');
        $scopes = ['read'];
        if ($access !== 'read') {
            abort_unless(bouncer()->hasPermission('workspace.edit'), 403);
            $scopes[] = 'write';
            if ($access === 'manage') {
                $scopes[] = 'manage';
            }
        }
        $key = $this->issue($this->currentUser()->id, $scopes, $data['name'], null, 90 * 86400);
        session()->flash('mcp_new_key', $key['access_token']);

        return response()->json(['message' => 'Key created. Copy it from this page after it reloads.']);
    }

    /** Changes what an existing connection may do, within what the user's role allows. */
    public function updateAccess(int $id)
    {
        $data = request()->validate(['access' => 'required|in:read,write,manage']);
        $token = $this->connections->getModel()->newQuery()->where('kind', 'mcp_token')->where('user_id', $this->currentUser()->id)->findOrFail($id);
        $scopes = match ($data['access']) {
            'read' => ['read'],
            'write' => ['read', 'write'],
            'manage' => ['read', 'write', 'manage'],
        };
        abort_if(array_diff($scopes, self::grantable()), 403, 'Your role does not allow granting that access.');
        $token->data = array_merge($token->data ?? [], ['scopes' => $scopes]);
        $token->save();

        return response()->json(['message' => 'Access updated to '.implode(' + ', $scopes).'. It applies to the next request; refresh the connector in ChatGPT if new tools do not appear.']);
    }

    public function revoke(int $id)
    {
        $this->connections->getModel()->newQuery()->where('kind', 'mcp_token')->where('user_id', $this->currentUser()->id)->findOrFail($id)->delete();

        return response()->json(['message' => 'Access revoked.']);
    }

    public function index()
    {
        return view('workspace::settings.mcp', app(Dashboard::class)->data($this->currentUser()));
    }

    /** Runs one of the original tools; used by the Legacy tool provider. */
    public function runLegacy(string $name, array $args): mixed
    {
        return $this->runTool($name, $args);
    }

    /**
     * Tool definitions: name => [description, properties, required, scope, read-only].
     */
    public function definitions(): array
    {
        $id = ['type' => 'integer', 'description' => 'Company (lead) id from search_leads, search or blacksync_opportunities.'];

        return [
            'search' => ['Search the CRM (companies, contacts, deals). Returns ids to pass to fetch.', ['query' => ['type' => 'string', 'description' => 'Words to look for.']], ['query'], 'read', true],
            'fetch' => ['Fetch the full record for an id returned by search (company:ID, contact:ID or deal:ID).', ['id' => ['type' => 'string']], ['id'], 'read', true],
            'search_leads' => ['Search companies and their contacts inside your CRM data scope.', ['query' => ['type' => 'string']], [], 'read', true],
            'get_lead' => ['Get contacts, opportunities, notes, tasks and the BlackSync fit for one visible company.', ['lead_id' => $id], ['lead_id'], 'read', true],
            'list_opportunities' => ['List visible deals and their current pipeline stages.', ['status' => ['type' => 'string', 'enum' => ['open', 'won', 'lost', 'all']]], [], 'read', true],
            'list_my_tasks' => ['List your open tasks, calls and meetings, overdue first.', ['days_ahead' => ['type' => 'integer', 'description' => 'Include tasks due within this many days (default 7).']], [], 'read', true],
            'list_sources' => ['List acquisition sources and actual company counts in your CRM scope.', [], [], 'read', true],
            'list_customers' => ['List customer relationships in your CRM scope. Lifecycle is distinct from subscription and campaign status.', ['query' => ['type' => 'string'], 'status' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50]], [], 'read', true],
            'get_revenue_metrics' => ['Read verified billing metrics, in one currency, with finance permission. Unconnected, stale or variable pricing is explicitly unavailable.', ['from' => ['type' => 'string', 'format' => 'date'], 'to' => ['type' => 'string', 'format' => 'date'], 'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$']], [], 'read', true],
            'list_native_accounts' => ['List only your connected BlackSync.si accounts and explicitly shared accounts; no credentials are returned.', [], [], 'read', true],
            'get_native_snapshot' => ['Read the most recently synchronized BlackSync.si resources for an authorized connection. This does not trigger calls, enrollment or a live provider request. Call history is bounded; check coverage and sync time.', ['connection_id' => ['type' => 'integer'], 'resource' => ['type' => 'string', 'enum' => ['agents', 'campaigns', 'calls', 'analytics', 'meetings', 'overview']]], ['connection_id', 'resource'], 'read', true],
            'list_tickets' => ['List client tickets attached to visible companies.', [], [], 'read', true],
            'blacksync_opportunities' => ['Companies ranked by how well BlackSync (AI phone agents for speed to lead, 24/7 answering, reactivation and booking) fits them, with use cases, integration points and the pitch to use.', ['fit' => ['type' => 'string', 'enum' => ['hot', 'warm', 'cold', 'none', 'any']], 'limit' => ['type' => 'integer', 'description' => '1-50, default 20.']], [], 'read', true],
            'pipeline_summary' => ['Open pipeline totals by stage, plus deals won this month.', [], [], 'read', true],
            'analyze_blacksync_fit' => ['Re-run the BlackSync opportunity agent on a company (reads their CRM history and website) and store the new score.', ['lead_id' => $id, 'website' => ['type' => 'string', 'description' => 'Optional company website to use.']], ['lead_id'], 'write', false],
            'create_lead' => ['Create a company, optionally with a first contact. Does not contact anyone.', ['company' => ['type' => 'string'], 'contact_name' => ['type' => 'string'], 'email' => ['type' => 'string'], 'phone' => ['type' => 'string'], 'title' => ['type' => 'string'], 'website' => ['type' => 'string']], ['company'], 'write', false],
            'add_note' => ['Add a note to a visible company.', ['lead_id' => $id, 'body' => ['type' => 'string']], ['lead_id', 'body'], 'write', false],
            'log_call' => ['Log a call that already happened with a visible company.', ['lead_id' => $id, 'summary' => ['type' => 'string'], 'title' => ['type' => 'string']], ['lead_id', 'summary'], 'write', false],
            'create_task' => ['Create an internal follow-up task; does not contact anyone.', ['lead_id' => $id, 'title' => ['type' => 'string'], 'due_at' => ['type' => 'string', 'description' => 'ISO date/time.']], ['lead_id', 'title'], 'write', false],
            'move_opportunity' => ['Move a deal to another stage of its pipeline (by stage name or id; use "won" or "lost" to close it).', ['opportunity_id' => ['type' => 'integer'], 'stage' => ['type' => 'string']], ['opportunity_id', 'stage'], 'write', false],
            'create_ticket' => ['Create a client ticket attached to a visible company.', ['lead_id' => $id, 'title' => ['type' => 'string'], 'body' => ['type' => 'string']], ['lead_id', 'title'], 'write', false],
        ];
    }

    /**
     * The MCP endpoint speaks JSON-RPC over POST (Streamable HTTP, JSON responses).
     * It offers no server-initiated SSE stream, so GET answers 405 as the spec allows.
     */
    public function stream()
    {
        return response()->json(['error' => 'This MCP server answers POST requests with JSON and offers no SSE stream.'], 405)->header('Allow', 'POST');
    }

    /**
     * Signs in the bearer token's user for this request and returns the grant,
     * or the 401 response to send. Shared by MCP and the REST API.
     */
    public function authenticate(string $resource = 'mcp'): Context|JsonResponse
    {
        $token = $this->findToken((string) request()->bearerToken());
        if (! $token) {
            return response()->json(['error' => 'invalid_token', 'error_description' => 'Sign in again: the access token is missing, expired or revoked.'], 401)
                ->header('WWW-Authenticate', 'Bearer resource_metadata="'.url('/.well-known/oauth-protected-resource/'.$resource).'", scope="read write manage"');
        }
        $user = UserProxy::modelClass()::query()->where('status', 1)->find($token->user_id);
        if (! $user) {
            return response()->json(['error' => 'invalid_token', 'error_description' => 'This CRM user is deactivated.'], 401);
        }
        auth()->guard('user')->setUser($user);
        abort_unless(bouncer()->hasPermission('workspace'), 403, 'Your CRM role has no workspace access.');
        $this->touch($token);
        $scopes = array_values(array_intersect($token->data['scopes'] ?? ['read'], self::grantable()));

        return new Context($user, $scopes ?: ['read'], $token->id, mb_substr((string) request()->userAgent(), 0, 95) ?: ($token->data['name'] ?? null));
    }

    public function handle(Server $server)
    {
        $context = $this->authenticate();
        if ($context instanceof JsonResponse) {
            return $context;
        }

        $body = json_decode(request()->getContent(), true);
        if (! is_array($body)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32700, 'message' => 'Parse error: send one JSON-RPC 2.0 object.']], 400);
        }
        if (array_is_list($body)) {
            return response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Batch requests are not supported.']], 400);
        }
        $id = $body['id'] ?? null;
        $method = (string) ($body['method'] ?? '');
        if (str_starts_with($method, 'notifications/') || ($method === '' && (isset($body['result']) || isset($body['error'])))) {
            return response('', 202);
        }

        $params = (array) ($body['params'] ?? []);

        $result = match ($method) {
            'initialize' => [
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::VERSIONS, true) ? $params['protocolVersion'] : '2025-06-18',
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'blacksync-crm', 'title' => 'BlackSync CRM', 'version' => Server::VERSION, 'websiteUrl' => url('/')],
                'instructions' => $this->instructions($context),
            ],
            'ping' => (object) [],
            'tools/list' => ['tools' => $server->list($context)],
            'tools/call' => $server->call((string) ($params['name'] ?? ''), (array) ($params['arguments'] ?? []), $context),
            'resources/list' => ['resources' => []],
            'prompts/list' => ['prompts' => []],
            default => null,
        };

        if ($result === null) {
            return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => "Method not found: {$method}"]]);
        }

        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public const VERSIONS = ['2024-11-05', '2025-03-26', '2025-06-18', '2025-11-25'];

    protected function instructions(Context $context): string
    {
        $access = $context->allows('manage') ? 'full management' : ($context->allows('write') ? 'read and routine changes' : 'read-only');

        return 'BlackSync CRM. Companies are the main records ("leads" in older tools); contacts belong to companies; opportunities are deals in pipeline stages. '
            .'Start with search or search_companies / search_contacts / search_opportunities, then act by id. get_crm_schema lists pipelines, stages, sources, statuses, tags and custom fields; list_team_members gives user ids for assignment. '
            .'Every change returns what changed (previous and new values), the record ids and an audit_id; undo_ai_change reverses most changes. '
            .'Pass idempotency_key on creates when retrying so nothing is duplicated; creates also detect existing duplicates. '
            .'Deletes, merges, bulk changes, sending email, campaign actions and Stripe imports answer confirmation_required first: show the preview to the user and repeat the call with confirm_token only after they agree. '
            ."This connection has {$access} access".($context->allows('manage') ? '.' : '; more can be granted in CRM Settings → AI Integrations.');
    }

    /** Records when and by which client a connection was last used (at most once a minute). */
    protected function touch($token): void
    {
        $data = $token->data ?? [];
        if (($data['last_used_at'] ?? 0) > time() - 60) {
            return;
        }
        $data['last_used_at'] = time();
        $data['last_client'] = mb_substr((string) request()->userAgent(), 0, 95);
        $token->data = $data;
        $token->saveQuietly();
    }

    protected function organizations()
    {
        return $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery());
    }

    protected function organizationFor(array $args)
    {
        return $this->organizations()->with('persons')->findOrFail((int) ($args['lead_id'] ?? 0));
    }

    protected function runTool(string $name, array $args): mixed
    {
        return match ($name) {
            'search' => $this->search((string) ($args['query'] ?? '')),
            'fetch' => $this->fetchRecord((string) ($args['id'] ?? '')),
            'search_leads' => $this->organizations()->where('name', 'like', '%'.mb_substr((string) ($args['query'] ?? ''), 0, 255).'%')->orderBy('name')->limit(50)->get(['id', 'name', 'user_id'])
                ->map(fn ($organization) => ['id' => $organization->id, 'name' => $organization->name, 'url' => route('admin.workspace.leads.view', $organization->id)])->values()->all(),
            'list_sources' => $this->platformSources(),
            'list_customers' => $this->platformCustomers($args),
            'get_revenue_metrics' => $this->platformRevenue($args),
            'list_native_accounts' => app(NativeAccountController::class)->visible(app(ConnectionRepository::class))->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->data['account_name'] ?? null, 'account_type' => $c->data['account_type'] ?? null, 'status' => $c->status, 'synced_at' => $c->synced_at?->toIso8601String(), 'url' => route('admin.workspace.native.show', $c->id)])->all(),
            'get_native_snapshot' => $this->platformNative($args),
            'get_lead' => $this->lead($this->organizationFor($args)),
            'list_opportunities' => $this->opportunities((string) ($args['status'] ?? 'open')),
            'list_my_tasks' => $this->myTasks((int) ($args['days_ahead'] ?? 7)),
            'list_tickets' => app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'ticket')->whereIn('organization_id', $this->organizations()->select('id'))->latest()->limit(50)->get()->toArray(),
            'blacksync_opportunities' => $this->blacksync((string) ($args['fit'] ?? 'any'), (int) ($args['limit'] ?? 20)),
            'pipeline_summary' => $this->pipelineSummary(),
            'analyze_blacksync_fit' => $this->analyzeFit($args),
            'create_lead' => $this->createLead($args),
            'move_opportunity' => $this->moveOpportunity($args),
            'create_ticket' => $this->createTicket($args),
            default => $this->addActivity($name, $args),
        };
    }

    /**
     * ChatGPT-style search: ids, titles and links.
     */
    protected function search(string $query): array
    {
        $query = trim(mb_substr($query, 0, 200));
        $like = '%'.$query.'%';
        $results = [];

        foreach ($this->organizations()->where('name', 'like', $like)->orderBy('name')->limit(10)->get(['id', 'name']) as $organization) {
            $results[] = ['id' => 'company:'.$organization->id, 'title' => $organization->name, 'url' => route('admin.workspace.leads.view', $organization->id)];
        }

        $persons = $this->scopeOwned(app(PersonRepository::class)->getModel()->newQuery())
            ->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('emails', 'like', $like)->orWhere('contact_numbers', 'like', $like))
            ->limit(10)->get(['id', 'name', 'organization_id', 'job_title']);

        foreach ($persons as $person) {
            $results[] = ['id' => 'contact:'.$person->id, 'title' => $person->name.($person->job_title ? ' ('.$person->job_title.')' : ''), 'url' => $person->organization_id ? route('admin.workspace.leads.view', $person->organization_id) : route('admin.contacts.persons.view', $person->id)];
        }

        foreach ($this->scopeOwned(app(LeadRepository::class)->getModel()->newQuery())->where('title', 'like', $like)->latest()->limit(10)->get(['id', 'title']) as $lead) {
            $results[] = ['id' => 'deal:'.$lead->id, 'title' => $lead->title, 'url' => route('admin.leads.view', $lead->id)];
        }

        return ['results' => $results];
    }

    /**
     * ChatGPT-style fetch of one search result.
     */
    protected function fetchRecord(string $id): array
    {
        abort_unless(preg_match('/^(company|contact|deal):(\d+)$/', $id, $match), 422, 'Use an id from search, like company:12.');

        [$kind, $key] = [$match[1], (int) $match[2]];

        if ($kind === 'contact') {
            $person = $this->scopeOwned(app(PersonRepository::class)->getModel()->newQuery())->findOrFail($key);

            if ($person->organization_id && $organization = $this->organizations()->with('persons')->find($person->organization_id)) {
                $lead = $this->lead($organization);

                return ['id' => $id, 'title' => $person->name, 'text' => json_encode(['contact' => $person->only(['id', 'name', 'job_title', 'emails', 'contact_numbers']), 'company' => $lead], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'url' => $lead['url'], 'metadata' => ['type' => 'contact']];
            }

            return ['id' => $id, 'title' => $person->name, 'text' => json_encode($person->only(['id', 'name', 'job_title', 'emails', 'contact_numbers']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'url' => route('admin.contacts.persons.view', $person->id), 'metadata' => ['type' => 'contact']];
        }

        if ($kind === 'deal') {
            $lead = $this->scopeOwned(app(LeadRepository::class)->getModel()->newQuery())->with(['stage', 'pipeline', 'person', 'user'])->findOrFail($key);

            return ['id' => $id, 'title' => $lead->title, 'text' => json_encode($this->presentDeal($lead) + ['description' => $lead->description], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'url' => route('admin.leads.view', $lead->id), 'metadata' => ['type' => 'deal']];
        }

        $lead = $this->lead($this->organizations()->with('persons')->findOrFail($key));

        return ['id' => $id, 'title' => $lead['name'], 'text' => json_encode($lead, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'url' => $lead['url'], 'metadata' => ['type' => 'company']];
    }

    /**
     * Everything about a company, trimmed for a model to read.
     */
    protected function lead($organization): array
    {
        $view = app(LeadController::class)->view($organization->id)->getData();

        $fit = BlacksyncFitProxy::modelClass()::query()->find($organization->id);

        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'url' => route('admin.workspace.leads.view', $organization->id),
            'owner' => $organization->user?->name,
            'contacts' => $organization->persons->map(fn ($person) => $person->only(['id', 'name', 'job_title', 'emails', 'contact_numbers']))->values(),
            'opportunities' => collect($view['opportunities'])->map(fn ($lead) => $this->presentDeal($lead))->values(),
            'open_tasks' => collect($view['tasks'])->map(fn ($task) => ['id' => $task->id, 'type' => $task->type === 'lunch' ? 'task' : $task->type, 'title' => $task->title, 'due' => $task->schedule_from?->toIso8601String(), 'owner' => $task->user?->name])->values(),
            'recent_activity' => collect($view['timeline'])->take(25)->map(fn ($item) => $this->presentTimeline($item))->values(),
            'acquisition' => DB::table('workspace_lead_profiles as p')->leftJoin('workspace_acquisition_sources as original', 'original.id', '=', 'p.original_source_id')->leftJoin('workspace_acquisition_sources as latest', 'latest.id', '=', 'p.latest_source_id')->where('p.organization_id', $organization->id)->first(['original.label as original_source', 'latest.label as latest_source', 'p.acquired_at', 'p.last_contact_at', 'p.next_follow_up_at', 'p.product_interest', 'p.lifecycle', 'p.lead_score']),
            'blacksync_fit' => $fit?->score !== null ? ['score' => $fit->score, 'fit' => $fit->fit, 'website' => $fit->website] + ($fit->analysis ?? []) : null,
        ];
    }

    protected function platformSources(): array
    {
        $counts = DB::table('workspace_lead_profiles')->whereIn('organization_id', $this->organizations()->select('id'))->selectRaw('original_source_id, COUNT(*) as total')->groupBy('original_source_id')->pluck('total', 'original_source_id');

        return DB::table('workspace_acquisition_sources')->orderBy('label')->get()->map(fn ($source) => ['code' => $source->code, 'name' => $source->label, 'company_count' => (int) ($counts[$source->id] ?? 0), 'active' => (bool) $source->active])->all();
    }

    protected function platformCustomers(array $args): array
    {
        $data = Validator::make($args, ['query' => 'nullable|string|max:200', 'status' => 'nullable|string|max:40', 'limit' => 'nullable|integer|min:1|max:50'])->validate();

        return DB::table('workspace_customers as c')->join('organizations as o', 'o.id', '=', 'c.organization_id')->whereIn('o.id', $this->organizations()->select('id'))->when(! empty($data['query']), fn ($q) => $q->where('o.name', 'like', '%'.addcslashes($data['query'], '%_\\').'%'))->when(! empty($data['status']), fn ($q) => $q->where('c.lifecycle', $data['status']))->orderBy('o.name')->limit($data['limit'] ?? 30)->get(['c.id', 'c.organization_id', 'o.name', 'c.customer_type', 'c.lifecycle', 'c.started_at'])->map(fn ($c) => (array) $c + ['url' => route('admin.workspace.customers.show', $c->id)])->all();
    }

    protected function platformRevenue(array $args): array
    {
        abort_unless(bouncer()->hasPermission('workspace.finance'), 403);
        $data = Validator::make($args, ['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'currency' => 'nullable|regex:/^[A-Z]{3}$/'])->validate();

        return app(RevenueMetrics::class)->data($this->authorizedUserIds(), isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : null, isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : null, $data['currency'] ?? 'USD');
    }

    protected function platformNative(array $args): array
    {
        $data = Validator::make($args, ['connection_id' => 'required|integer', 'resource' => 'required|in:agents,campaigns,calls,analytics,meetings,overview'])->validate();
        $connection = app(NativeAccountController::class)->account($data['connection_id']);

        return ['connection_id' => $connection->id, 'account_name' => $connection->data['account_name'] ?? null, 'status' => $connection->status, 'synced_at' => $connection->synced_at?->toIso8601String(), 'call_history_coverage' => $connection->data['call_history_coverage'] ?? null, 'records' => app(NativeClient::class)->records($connection, $data['resource'])->take(100)->map(fn ($r) => $r->data)->all()];
    }

    protected function presentTimeline($item): array
    {
        $item = is_array($item) ? $item : (method_exists($item, 'toArray') ? $item->toArray() : (array) $item);

        return collect($item)->only(['type', 'kind', 'title', 'subject', 'comment', 'body', 'summary', 'created_at', 'at', 'date'])
            ->map(fn ($value) => is_string($value) ? Str::limit(strip_tags($value), 600) : $value)
            ->all();
    }

    protected function presentDeal($lead): array
    {
        return [
            'id' => $lead->id,
            'title' => $lead->title,
            'value' => (float) $lead->lead_value,
            'stage' => $lead->stage?->name,
            'stage_code' => $lead->stage?->code,
            'pipeline' => $lead->pipeline?->name,
            'contact' => $lead->person?->name,
            'owner' => $lead->user?->name,
            'expected_close_date' => $lead->expected_close_date ? Carbon::parse($lead->expected_close_date)->toDateString() : null,
        ];
    }

    protected function opportunities(string $status): array
    {
        return $this->scopeOwned(app(LeadRepository::class)->getModel()->newQuery())
            ->with(['stage', 'pipeline', 'person', 'user'])
            ->when($status === 'open', fn ($query) => $query->whereHas('stage', fn ($stage) => $stage->whereNotIn('code', ['won', 'lost'])))
            ->when(in_array($status, ['won', 'lost']), fn ($query) => $query->whereHas('stage', fn ($stage) => $stage->where('code', $status)))
            ->latest()->limit(50)->get()
            ->map(fn ($lead) => $this->presentDeal($lead))->values()->all();
    }

    protected function myTasks(int $days): array
    {
        $days = max(0, min(60, $days ?: 7));

        $tasks = app(ActivityRepository::class)->getModel()->newQuery()
            ->where('user_id', $this->currentUser()->id)
            ->where('is_done', 0)
            ->whereIn('type', ['call', 'meeting', 'lunch'])
            ->where(fn ($query) => $query->whereNull('schedule_from')->orWhere('schedule_from', '<=', now()->addDays($days)->endOfDay()))
            ->orderByRaw('schedule_from is null')
            ->orderBy('schedule_from')
            ->limit(50)
            ->get();

        $companies = DB::table('workspace_organization_activities')->whereIn('activity_id', $tasks->pluck('id'))->pluck('organization_id', 'activity_id');

        return $tasks->map(fn ($task) => [
            'id' => $task->id,
            'type' => $task->type === 'lunch' ? 'task' : $task->type,
            'title' => $task->title,
            'notes' => $task->comment ? Str::limit(strip_tags($task->comment), 300) : null,
            'due' => $task->schedule_from?->toIso8601String(),
            'overdue' => $task->schedule_from && $task->schedule_from->isPast(),
            'company_id' => $companies[$task->id] ?? null,
        ])->values()->all();
    }

    protected function blacksync(string $fit, int $limit): array
    {
        $rows = BlacksyncFitProxy::modelClass()::query()
            ->whereNotNull('score')
            ->whereIn('organization_id', $this->organizations()->select('id'))
            ->when(in_array($fit, ['hot', 'warm', 'cold', 'none']), fn ($query) => $query->where('fit', $fit))
            ->with('organization')
            ->orderByDesc('score')
            ->limit(max(1, min(50, $limit ?: 20)))
            ->get();

        return [
            'about_blacksync' => config('workspace.blacksync.profile'),
            'companies' => $rows->map(fn ($row) => [
                'lead_id' => $row->organization_id,
                'company' => $row->organization?->name,
                'url' => route('admin.workspace.leads.view', $row->organization_id),
                'website' => $row->website,
                'score' => $row->score,
                'fit' => $row->fit,
                'summary' => $row->analysis['summary'] ?? null,
                'use_cases' => collect($row->analysis['use_cases'] ?? [])->pluck('title')->all(),
                'integration_points' => $row->analysis['integration_points'] ?? [],
                'pitch' => $row->analysis['pitch'] ?? null,
                'first_step' => $row->analysis['first_step'] ?? null,
                'analyzed_at' => $row->analyzed_at?->toIso8601String(),
            ])->values()->all(),
            'not_analyzed' => $this->organizations()->whereNotIn('id', BlacksyncFitProxy::modelClass()::query()->whereNotNull('score')->select('organization_id'))->count(),
        ];
    }

    protected function pipelineSummary(): array
    {
        $deals = $this->scopeOwned(app(LeadRepository::class)->getModel()->newQuery())->with(['stage', 'pipeline'])->get();

        $open = $deals->filter(fn ($lead) => ! in_array($lead->stage?->code, ['won', 'lost']));

        return [
            'open_deals' => $open->count(),
            'open_value' => round((float) $open->sum('lead_value'), 2),
            'by_stage' => $open->groupBy(fn ($lead) => ($lead->pipeline?->name ?? 'Pipeline').' / '.($lead->stage?->name ?? 'Unknown'))
                ->map(fn ($group, $stage) => ['stage' => $stage, 'deals' => $group->count(), 'value' => round((float) $group->sum('lead_value'), 2)])->values()->all(),
            'won_this_month' => [
                'deals' => $deals->filter(fn ($lead) => $lead->stage?->code === 'won' && $lead->closed_at && Carbon::parse($lead->closed_at)->isSameMonth(now()))->count(),
                'value' => round((float) $deals->filter(fn ($lead) => $lead->stage?->code === 'won' && $lead->closed_at && Carbon::parse($lead->closed_at)->isSameMonth(now()))->sum('lead_value'), 2),
            ],
        ];
    }

    protected function analyzeFit(array $args): array
    {
        $organization = $this->organizationFor($args);

        $input = validator($args, ['website' => 'nullable|string|max:255'])->validate();

        $fit = app(OpportunityAgent::class)->analyze($organization, $this->currentUser()->id, array_key_exists('website', $input) ? (string) $input['website'] : null);

        return ['lead_id' => $organization->id, 'company' => $organization->name, 'score' => $fit->score, 'fit' => $fit->fit, 'website' => $fit->website, 'source' => $fit->source] + ($fit->analysis ?? []);
    }

    protected function createLead(array $args): array
    {
        $input = validator($args, [
            'company' => 'required|string|max:255|unique:organizations,name',
            'contact_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'title' => 'nullable|string|max:255',
            'website' => 'nullable|string|max:255',
        ])->validate();

        $userId = $this->currentUser()->id;

        $organization = DB::transaction(function () use ($input, $userId) {
            Event::dispatch('contacts.organization.create.before');

            $organization = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => $input['company'], 'user_id' => $userId]);

            Event::dispatch('contacts.organization.create.after', $organization);

            $statuses = app(LeadStatusRepository::class);
            $statuses->assign([$organization->id], $statuses->ordered()->first()?->id);

            if (! empty($input['contact_name'])) {
                Event::dispatch('contacts.person.create.before');

                $person = app(PersonRepository::class)->create([
                    'entity_type' => 'persons',
                    'name' => $input['contact_name'],
                    'job_title' => $input['title'] ?? null,
                    'emails' => ! empty($input['email']) ? [['value' => $input['email'], 'label' => 'work']] : [],
                    'contact_numbers' => ! empty($input['phone']) ? [['value' => $input['phone'], 'label' => 'work']] : [],
                    'organization_id' => $organization->id,
                    'user_id' => $userId,
                ]);

                Event::dispatch('contacts.person.create.after', $person);
            }

            if ($host = app(WebsiteScanner::class)->host($input['website'] ?? null)) {
                BlacksyncFitProxy::modelClass()::query()->create(['organization_id' => $organization->id, 'website' => $host]);
            }

            return $organization;
        });

        return ['lead_id' => $organization->id, 'company' => $organization->name, 'url' => route('admin.workspace.leads.view', $organization->id)];
    }

    protected function moveOpportunity(array $args): array
    {
        $lead = $this->scopeOwned(app(LeadRepository::class)->getModel()->newQuery())->with('pipeline.stages')->findOrFail((int) ($args['opportunity_id'] ?? 0));

        $wanted = trim((string) ($args['stage'] ?? ''));

        $stage = $lead->pipeline->stages->first(fn ($stage) => (string) $stage->id === $wanted || strcasecmp($stage->name, $wanted) === 0 || strcasecmp((string) $stage->code, $wanted) === 0);

        abort_unless($stage, 422, 'Unknown stage. Stages in this pipeline: '.$lead->pipeline->stages->pluck('name')->implode(', ').'.');

        Event::dispatch('lead.update.before', $lead->id);

        $lead = app(LeadRepository::class)->update(['entity_type' => 'leads', 'lead_pipeline_stage_id' => $stage->id], $lead->id, ['lead_pipeline_stage_id']);

        Event::dispatch('lead.update.after', $lead);

        return ['opportunity_id' => $lead->id, 'title' => $lead->title, 'stage' => $stage->name];
    }

    protected function createTicket(array $args): array
    {
        $organization = $this->organizationFor($args);

        $input = validator($args, ['title' => 'required|string|max:255', 'body' => 'nullable|string|max:40000'])->validate();

        return app(RecordRepository::class)->create(['kind' => 'ticket', 'organization_id' => $organization->id, 'title' => $input['title'], 'user_id' => $this->currentUser()->id, 'status' => 'open', 'data' => ['body' => $input['body'] ?? '']])->toArray();
    }

    /**
     * add_note, log_call and create_task.
     */
    protected function addActivity(string $name, array $args): array
    {
        $organization = $this->organizationFor($args);

        $rules = match ($name) {
            'add_note' => ['body' => 'required|string|max:40000', 'title' => 'nullable|string|max:255'],
            'log_call' => ['summary' => 'required|string|max:40000', 'title' => 'nullable|string|max:255'],
            default => ['title' => 'required|string|max:255', 'body' => 'nullable|string|max:40000', 'due_at' => 'nullable|date'],
        };

        $input = validator($args, $rules)->validate();

        $at = ! empty($input['due_at']) ? Carbon::parse($input['due_at']) : now();

        $values = match ($name) {
            'add_note' => ['type' => 'note', 'title' => $input['title'] ?? 'AI connector note', 'comment' => $input['body'], 'is_done' => 1],
            'log_call' => ['type' => 'call', 'title' => $input['title'] ?? 'Call with '.$organization->name, 'comment' => $input['summary'], 'is_done' => 1, 'schedule_from' => now(), 'schedule_to' => now()],
            default => ['type' => 'lunch', 'title' => $input['title'], 'comment' => $input['body'] ?? null, 'is_done' => 0, 'schedule_from' => $at, 'schedule_to' => $at->copy()->addMinutes(30)],
        };

        $activity = app(ActivityRepository::class)->create($values + ['user_id' => $this->currentUser()->id]);

        if ($person = $organization->persons->first()) {
            $activity->persons()->attach($person->id);
        }

        DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organization->id, 'activity_id' => $activity->id]);

        return ['activity_id' => $activity->id, 'type' => $name === 'create_task' ? 'task' : $activity->type, 'title' => $activity->title, 'lead_id' => $organization->id];
    }
}
