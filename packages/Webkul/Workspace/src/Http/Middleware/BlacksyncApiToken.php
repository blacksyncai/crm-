<?php

namespace Webkul\Workspace\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * Signs in a BlackSync AI integration token (bsc_…) for /api/blacksync/v1.
 *
 * A token names its workspace, so the app uses one host for every
 * workspace: the token switches the request into that workspace's
 * database and acts as the admin who created it.
 */
class BlacksyncApiToken
{
    public const KIND = 'blacksync_api_token';

    /** bsc_{workspace}_{id}_{secret}; the main workspace is "main". */
    public const PATTERN = '/^bsc_([a-z0-9-]{3,40})_([a-z0-9]{20})_([A-Za-z0-9]{64})$/';

    public function __construct(protected Tenancy $tenancy) {}

    public function handle(Request $request, Closure $next)
    {
        // Errors from this API are always JSON, whatever the client sends.
        $request->headers->set('Accept', 'application/json');

        $token = $this->resolve((string) $request->bearerToken());
        if (! $token) {
            return response()->json(['message' => 'The BlackSync CRM token is missing, wrong or revoked. Create a new one in Settings → Integrations → BlackSync AI.'], 401);
        }
        $user = UserProxy::modelClass()::query()->where('status', 1)->find($token->user_id);
        if (! $user) {
            return response()->json(['message' => 'The CRM user who created this token is deactivated. Create a new token.'], 401);
        }
        auth()->guard('user')->setUser($user);
        $request->attributes->set('blacksync_token', $token);

        $data = $token->data ?? [];
        if (($data['last_used_at'] ?? 0) < time() - 60) {
            $data['last_used_at'] = time();
            $token->data = $data;
            $token->saveQuietly();
        }

        return $next($request);
    }

    protected function resolve(string $value)
    {
        if (! preg_match(self::PATTERN, $value, $match)) {
            return null;
        }
        if ($match[1] === 'main') {
            $this->tenancy->activateMain();
        } else {
            $tenant = $this->tenancy->find($match[1]);
            if (! $tenant || ! $tenant->ready_at || in_array($tenant->status, ['failed', 'deleted', 'suspended'], true)) {
                return null;
            }
            $this->tenancy->activate($tenant);
        }
        $token = app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', self::KIND)->where('address', $match[2])->first();

        return $token && hash_equals($token->credentials['token_hash'] ?? '', hash('sha256', $match[3])) ? $token : null;
    }

    /** Workspace part of a new token for the current workspace. */
    public static function workspaceKey(): string
    {
        return app(Tenancy::class)->current()->slug ?? 'main';
    }
}
