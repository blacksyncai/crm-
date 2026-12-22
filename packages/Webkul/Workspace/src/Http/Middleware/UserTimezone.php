<?php

namespace Webkul\Workspace\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Webkul\Workspace\Platform\Timezones;

/** Shows each signed-in person their own time zone, once this database stores UTC. */
class UserTimezone
{
    public function __construct(protected Timezones $zones) {}

    public function handle(Request $request, Closure $next)
    {
        if ($this->zones->perUserActive()) {
            $user = auth()->guard('user')->user();
            $this->zones->apply($this->zones->zoneFor($user?->id));
        }

        return $next($request);
    }
}
