<?php

namespace Webkul\Workspace\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Throwable;
use Webkul\Workspace\Http\Controllers\ClerkController;
use Webkul\Workspace\Services\ClerkAuth;

class ClerkSession
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->hasSession() && $request->session()->has('clerk.session_id') && $request->routeIs('admin.session.destroy')) {
            return app(ClerkController::class)->logout();
        }

        if ($request->hasSession() && $request->session()->has('clerk.session_id') && auth()->guard('user')->check() && ! $request->routeIs('admin.workspace.clerk.login', 'admin.workspace.clerk.exchange', 'admin.workspace.clerk.logout', 'admin.workspace.clerk.account')) {
            try {
                $active = app(ClerkAuth::class)->sessionActive($request->session()->get('clerk.session_id'), $request->session()->get('clerk.subject'));
            } catch (Throwable $exception) {
                report($exception);
                $active = false;
            }
            if (! $active) {
                auth()->guard('user')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->expectsJson() ? response()->json(['message' => 'Your Clerk session expired. Sign in again.'], 401) : redirect()->route('admin.workspace.clerk.login');
            }
        }

        return $next($request);
    }
}
