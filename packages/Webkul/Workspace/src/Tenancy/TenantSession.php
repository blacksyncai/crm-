<?php

namespace Webkul\Workspace\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

/**
 * Pins a browser session to the workspace it signed in to. The session lives in the
 * main database; the workspace key it carries decides which database the signed-in
 * user id is read from, so a user id can never be looked up in another workspace.
 */
class TenantSession
{
    public const KEY = 'workspace_tenant';

    public function __construct(protected Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next)
    {
        if (! $request->hasSession()) {
            return $next($request);
        }
        $session = $request->session();
        $key = $session->get(self::KEY);
        if ($key === null && collect(array_keys($session->all()))->contains(fn ($k) => str_starts_with($k, 'login_user_'))) {
            // Sessions from before workspaces existed belong to the main CRM.
            $key = Tenancy::MAIN;
            $session->put(self::KEY, $key);
        }
        if ($key !== null && $key !== Tenancy::MAIN) {
            $tenant = $this->tenancy->find($key);
            if (! $tenant || in_array($tenant->status, ['failed', 'deleted', 'suspended', 'provisioning'])) {
                $session->invalidate();

                return redirect()->route('admin.session.create')->with('warning', 'That workspace is not available. Sign in again.');
            }
            $this->tenancy->activate($tenant);
        } elseif ($key === Tenancy::MAIN) {
            $this->tenancy->activateMain();
        } elseif (is_string($request->query('ws')) && $request->is(trim(config('app.admin_path'), '/').'/workspace/join/*')) {
            // A signed-out visitor opening a workspace invitation.
            $tenant = $this->tenancy->find($request->query('ws'));
            abort_unless($tenant && $tenant->ready_at, 404);
            $this->tenancy->activate($tenant);
        }
        View::share('wsTenant', $this->tenancy->current());

        return $next($request);
    }
}
