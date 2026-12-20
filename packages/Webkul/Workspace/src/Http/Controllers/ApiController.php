<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Str;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Server;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * REST API v1 for apps that connect to the CRM natively (the BlackSync AI
 * calling app first). Authenticates with the same bearer tokens as MCP (API
 * keys from Settings → AI connections, or OAuth 2.1 access tokens) and runs
 * every request through the MCP tool server, so validation, grants, record
 * visibility, idempotency and the audit log are shared.
 */
class ApiController extends BaseController
{
    public const VERSION = '1.0.0';

    /** Route action => [tool, path parameter the tool takes as an argument]. */
    protected const ROUTES = [
        'pipelines' => ['list_pipelines'],
        'schema' => ['get_crm_schema'],
        'team' => ['list_team_members'],
        'contacts.index' => ['search_contacts'],
        'contacts.show' => ['get_contact', 'contact_id'],
        'contacts.store' => ['create_contact'],
        'contacts.update' => ['update_contact', 'contact_id'],
        'companies.index' => ['search_companies'],
        'companies.show' => ['get_company', 'company_id'],
        'companies.store' => ['create_company'],
        'companies.update' => ['update_company', 'company_id'],
        'opportunities.index' => ['search_opportunities'],
        'opportunities.show' => ['get_opportunity', 'opportunity_id'],
        'opportunities.store' => ['create_opportunity'],
        'opportunities.update' => ['update_opportunity', 'opportunity_id'],
        'calls.index' => ['list_calls'],
        'calls.show' => ['get_call', 'external_id'],
        'calls.store' => ['record_call'],
        'radar' => ['call_queue'],
        'tasks.store' => ['create_task'],
        'notes.store' => ['add_note'],
    ];

    public function __construct(protected Server $server) {}

    public function me()
    {
        return $this->run(function (Context $context) {
            $tenant = app(Tenancy::class)->current();

            return response()->json([
                'user' => ['id' => $context->user->id, 'name' => $context->user->name, 'email' => $context->user->email, 'role' => $context->user->role?->name],
                'scopes' => $context->scopes,
                'workspace' => [
                    'name' => $tenant->name ?? config('app.name'),
                    'slug' => $tenant->slug ?? null,
                    'crm_url' => url('/'),
                    'api_base' => app(Tenancy::class)->base().'/api/v1',
                    'mcp_url' => app(Tenancy::class)->base().'/mcp',
                ],
                'api_version' => self::VERSION,
            ]);
        });
    }

    /** Runs the tool mapped to the current route with the request's body, query and path id. */
    public function __invoke()
    {
        // Read from the route: positional binding would mix up the path id and the action default.
        $action = (string) request()->route('action');
        $id = request()->route('id');

        return $this->run(function (Context $context) use ($action, $id) {
            [$tool, $param] = self::ROUTES[$action] + [1 => null];
            $arguments = request()->isMethod('get') ? request()->query() : request()->json()->all();
            if ($param && $id !== null) {
                $arguments[$param] = $id;
            }
            if (($key = request()->header('Idempotency-Key')) && ! isset($arguments['idempotency_key']) && ! request()->isMethod('get')) {
                $arguments['idempotency_key'] = $key;
            }
            $result = $this->server->call($tool, $arguments, $context);

            if (! empty($result['isError'])) {
                $message = (string) ($result['content'][0]['text'] ?? 'The request was refused.');

                return response()->json(['error' => $this->code($message), 'message' => $message], $this->status($message));
            }
            $data = $result['structuredContent'] ?? json_decode($result['content'][0]['text'] ?? '[]', true);
            $status = request()->isMethod('post') && ($data['action'] ?? null) === 'created' ? 201 : 200;

            return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        });
    }

    protected function run(callable $handler)
    {
        $context = app(McpController::class)->authenticate();
        if ($context instanceof JsonResponse) {
            return $context;
        }

        return $handler($context)->header('Cache-Control', 'no-store')->header('X-BlackSync-Api', self::VERSION);
    }

    protected function status(string $message): int
    {
        return match (true) {
            Str::startsWith($message, ['No such record', 'Unknown tool']) => 404,
            Str::startsWith($message, 'Invalid input') => 422,
            Str::contains($message, ['idempotency_key was already used']) => 409,
            Str::contains($message, ['does not allow', 'access was granted', 'was granted', 'do not have access', 'outside your access', 'outside access']) => 403,
            Str::startsWith($message, 'The CRM could not complete') => 500,
            default => 422,
        };
    }

    protected function code(string $message): string
    {
        return match ($this->status($message)) {
            404 => 'not_found', 403 => 'forbidden', 409 => 'conflict', 500 => 'server_error', default => 'invalid_request',
        };
    }
}
