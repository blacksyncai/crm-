<?php

namespace Webkul\Workspace\Mcp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;

/**
 * Runs an existing CRM controller action with the given input, so MCP tools use
 * exactly the validation, permission checks and side effects the CRM screens use
 * instead of a second copy of that logic.
 */
class Internal
{
    public static function call(string $class, string $method, array $input = [], array $parameters = []): array
    {
        $original = app('request');
        $request = Request::create($original->getSchemeAndHttpHost().'/mcp-internal', 'POST', $input, [], [], ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => auth()->guard('user')->user());
        if ($original->hasSession()) {
            $request->setLaravelSession($original->session());
        }

        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');

        try {
            $response = app()->call([app($class), $method], $parameters);
        } finally {
            app()->instance('request', $original);
            Facade::clearResolvedInstance('request');
        }

        if ($response instanceof JsonResponse) {
            return (array) $response->getData(true);
        }

        if ($response instanceof RedirectResponse) {
            $message = $response->getSession()?->get('success');

            return array_filter(['ok' => true, 'message' => is_string($message) ? $message : null]);
        }

        return is_array($response) ? $response : ['ok' => true];
    }
}
