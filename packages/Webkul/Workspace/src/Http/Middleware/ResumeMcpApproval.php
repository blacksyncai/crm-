<?php

namespace Webkul\Workspace\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Krayin's login only returns users to pages in its own menu. When someone signs in
 * part-way through connecting ChatGPT or Claude, send them back to the approval page.
 */
class ResumeMcpApproval
{
    public const KEY = 'workspace.mcp.resume';

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (
            $request->isMethod('POST')
            && $request->route()?->getName() === 'admin.session.store'
            && auth()->guard('user')->check()
            && $request->hasSession()
            && ($url = $request->session()->pull(self::KEY))
            && str_starts_with($url, route('admin.workspace.mcp.authorize').'?')
        ) {
            return redirect()->to($url);
        }

        return $response;
    }
}
