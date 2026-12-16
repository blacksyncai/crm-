<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Routing\Controller as BaseController;
use Webkul\Workspace\Services\ClerkAuth;

/**
 * The public website at /. New people create an account through Clerk; the
 * account waits for an admin to approve it (see ClerkAuth::resolveUser).
 */
class LandingController extends BaseController
{
    public function __invoke(ClerkAuth $clerk)
    {
        $clerkReady = $clerk->configured();

        return view('workspace::landing', ['config' => [
            'signUpUrl' => $clerkReady ? route('admin.workspace.clerk.login', ['signup' => 1]) : route('admin.session.create'),
            'signInUrl' => $clerkReady ? route('admin.workspace.clerk.login') : route('admin.session.create'),
            'appUrl' => auth()->guard('user')->check() ? route('admin.workspace.inbox.index') : null,
            'assetBase' => asset('landing').'/',
            'iconUrl' => asset('branding/blacksync-icon.svg'),
            'mcpUrl' => url('/mcp'),
        ]]);
    }
}
