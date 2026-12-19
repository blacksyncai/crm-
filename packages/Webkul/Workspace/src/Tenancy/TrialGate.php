<?php

namespace Webkul\Workspace\Tenancy;

use Closure;
use Illuminate\Http\Request;
use Throwable;

/**
 * Keeps a workspace whose trial ended without a subscription (or whose subscription
 * was canceled) on its billing page. The main CRM is never gated.
 */
class TrialGate
{
    public function __construct(protected Tenancy $tenancy, protected SaasBilling $billing) {}

    public function handle(Request $request, Closure $next)
    {
        $tenant = $this->tenancy->current();
        if (! $tenant || ! auth()->guard('user')->check()) {
            return $next($request);
        }
        if (! $tenant->billing_synced_at || now()->diffInMinutes($tenant->billing_synced_at, true) > 360) {
            try {
                $this->billing->sync($tenant);
                $this->tenancy->refresh();
                $tenant = $this->tenancy->current();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
        $admin = trim(config('app.admin_path'), '/');
        $allowed = $request->routeIs('admin.workspace.subscription.*', 'admin.workspace.clerk.*', 'admin.session.*', 'admin.workspace.onboarding.*')
            || $request->is($admin.'/logout', $admin.'/workspace/clerk*');
        if (! $this->tenancy->usable($tenant) && ! $allowed) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Your BlackSync trial has ended. Add billing to keep using the CRM.', 'billing_url' => route('admin.workspace.subscription.index')], 402)
                : redirect()->route('admin.workspace.subscription.index');
        }

        return $next($request);
    }
}
