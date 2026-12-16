<?php

namespace Webkul\Workspace\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmbeddedWorkspace
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if ($request->boolean('panel') && $response instanceof RedirectResponse) {
            $target = $response->getTargetUrl();
            $parts = parse_url($target);
            if ((! isset($parts['host']) || $parts['host'] === $request->getHost()) && str_starts_with($parts['path'] ?? '', '/'.config('app.admin_path').'/workspace') && ! str_contains($parts['query'] ?? '', 'signature=')) {
                parse_str($parts['query'] ?? '', $query);
                $query['panel'] = 1;
                $base = strtok($target, '?#');
                $response->setTargetUrl($base.'?'.http_build_query($query).(isset($parts['fragment']) ? '#'.$parts['fragment'] : ''));
            }
        }

        return $response;
    }
}
