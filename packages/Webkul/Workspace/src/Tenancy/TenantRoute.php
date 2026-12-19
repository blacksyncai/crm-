<?php

namespace Webkul\Workspace\Tenancy;

use Closure;
use Illuminate\Http\Request;

/** Stateless routes under /t/{workspace}: MCP, OAuth token calls and webhooks. */
class TenantRoute
{
    public function __construct(protected Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next)
    {
        $slug = (string) $request->route('workspaceTenant');
        $request->route()->forgetParameter('workspaceTenant');
        $tenant = $this->tenancy->find($slug);
        abort_unless($tenant && $tenant->ready_at && ! in_array($tenant->status, ['failed', 'deleted', 'suspended']), 404);
        $this->tenancy->activate($tenant);

        return $next($request);
    }
}
