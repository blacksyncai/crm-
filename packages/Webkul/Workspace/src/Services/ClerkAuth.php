<?php

namespace Webkul\Workspace\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Webkul\User\Models\UserProxy;
use Webkul\User\Repositories\RoleRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Repositories\InvitationRepository;

class ClerkAuth
{
    public const PENDING_ROLE = 'Pending access';

    public function __construct(protected Connections $connections) {}

    public function settings(): array
    {
        $stored = $this->connections->settings('clerk');

        return ['publishable_key' => config('workspace.clerk.publishable_key') ?: ($stored['publishable_key'] ?? ''), 'secret_key' => config('workspace.clerk.secret_key') ?: ($stored['secret_key'] ?? '')];
    }

    public function configured(): bool
    {
        $settings = $this->settings();

        return (bool) ($settings['publishable_key'] && $settings['secret_key']);
    }

    public function issuer(?string $key = null): string
    {
        $key ??= $this->settings()['publishable_key'];
        if (! preg_match('/^pk_(test|live)_([A-Za-z0-9+\/_=-]+)$/', $key, $matches)) {
            throw new RuntimeException('Invalid Clerk publishable key.');
        }
        $decoded = base64_decode(strtr($matches[2], '-_', '+/'), true);
        if (! $decoded || ! str_ends_with($decoded, '$')) {
            throw new RuntimeException('Invalid Clerk instance address.');
        }
        $host = substr($decoded, 0, -1);
        if (! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i', $host) || filter_var($host, FILTER_VALIDATE_IP)) {
            throw new RuntimeException('Invalid Clerk instance address.');
        }

        return 'https://'.strtolower($host);
    }

    public function api(string $path): array
    {
        abort_unless($this->configured(), 503, 'Clerk is not connected yet.');
        $response = Http::withToken($this->settings()['secret_key'])->acceptJson()->timeout(15)->get('https://api.clerk.com/v1'.$path);
        if (! $response->successful()) {
            throw new RuntimeException('Clerk could not verify your account. Please try again.');
        }

        return $response->json();
    }

    public function verify(string $token): array
    {
        $issuer = $this->issuer();
        $cacheKey = 'workspace-clerk-jwks:'.hash('sha256', $issuer);
        $fetch = function () use ($issuer) {
            $response = Http::acceptJson()->timeout(10)->get($issuer.'/.well-known/jwks.json');
            if (! $response->successful() || ! is_array($response->json('keys'))) {
                throw new RuntimeException('Clerk signing keys are unavailable.');
            }

            return $response->json();
        };
        $jwks = Cache::remember($cacheKey, 3600, $fetch);
        $parts = explode('.', $token);
        abort_unless(count($parts) === 3, 401, 'Invalid Clerk session.');
        $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true);
        abort_unless(is_array($header) && ($header['alg'] ?? '') === 'RS256' && is_string($header['kid'] ?? null), 401, 'Invalid Clerk session.');
        if (! in_array($header['kid'], array_column($jwks['keys'], 'kid'), true)) {
            Cache::forget($cacheKey);
            $jwks = Cache::remember($cacheKey, 3600, $fetch);
        }
        $keys = JWK::parseKeySet(['keys' => array_values(array_filter($jwks['keys'], fn ($key) => ($key['kty'] ?? '') === 'RSA' && (! isset($key['alg']) || $key['alg'] === 'RS256')))], 'RS256');
        // Allow for a little clock difference with Clerk: a token used the instant it is minted (right after sign-up)
        // can otherwise look issued "in the future". Expiry is still checked strictly below.
        $leeway = JWT::$leeway;
        JWT::$leeway = 60;
        try {
            $claims = (array) JWT::decode($token, $keys);
        } finally {
            JWT::$leeway = $leeway;
        }
        $origin = rtrim((string) config('app.url'), '/');
        abort_unless(($claims['iss'] ?? '') === $issuer && ($claims['azp'] ?? '') === $origin, 401, 'Clerk session belongs to a different application.');
        abort_unless(isset($claims['exp'], $claims['sub'], $claims['sid']) && is_numeric($claims['exp']) && $claims['exp'] > time() && preg_match('/^user_[A-Za-z0-9]+$/', $claims['sub']) && preg_match('/^sess_[A-Za-z0-9]+$/', $claims['sid']), 401, 'Invalid Clerk session.');
        $session = $this->api('/sessions/'.rawurlencode($claims['sid']));
        abort_if(($session['status'] ?? '') === 'pending', 401, 'Complete your Clerk account setup before entering the CRM.');
        abort_unless(($session['status'] ?? '') === 'active' && ($session['user_id'] ?? '') === $claims['sub'], 401, 'Clerk session is no longer active.');

        return $claims;
    }

    public function resolveUser(string $subject, bool $allowPending = false)
    {
        $remote = $this->api('/users/'.rawurlencode($subject));
        abort_if(($remote['banned'] ?? false) || ($remote['locked'] ?? false), 403, 'This Clerk account is not active.');
        $primary = collect($remote['email_addresses'] ?? [])->firstWhere('id', $remote['primary_email_address_id'] ?? '');
        abort_unless(($primary['verification']['status'] ?? '') === 'verified' && filter_var($primary['email_address'] ?? '', FILTER_VALIDATE_EMAIL), 403, 'Verify your primary email in Clerk before accessing the CRM.');
        $email = strtolower($primary['email_address']);

        $created = false;
        $user = DB::transaction(function () use ($subject, $remote, $email, $allowPending, &$created) {
            $identity = DB::table('workspace_clerk_identities')->where('issuer', $this->issuer())->where('clerk_user_id', $subject)->lockForUpdate()->first();
            $users = app(UserRepository::class);
            if ($identity) {
                $user = $users->findOrFail($identity->user_id);
                abort_unless(strtolower($user->email) === $email, 403, 'Your CRM and Clerk email addresses no longer match. Contact your administrator.');
            } else {
                $user = $users->getModel()->newQuery()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                if (! $user) {
                    $invitation = app(InvitationRepository::class)->getModel()->newQuery()->where('email', $email)->whereNull('accepted_at')->where('expires_at', '>', now())->lockForUpdate()->first();
                    $name = mb_substr(trim(($remote['first_name'] ?? '').' '.($remote['last_name'] ?? '')) ?: $email, 0, 100);
                    if ($invitation) {
                        $user = $users->create(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(64)), 'role_id' => $invitation->role_id, 'view_permission' => $invitation->view_permission, 'status' => 1, 'created_by' => $invitation->invited_by]);
                        $invitation->update(['accepted_at' => now(), 'user_id' => $user->id]);
                    } else {
                        // Signed up from the website without an invitation: the account starts
                        // switched off, with no permissions, until an admin approves it.
                        $user = $users->create(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(64)), 'role_id' => $this->pendingRole()->id, 'view_permission' => 'individual', 'status' => 0]);
                        $created = true;
                    }
                }
                abort_unless($created || ($allowPending && $user->role?->name === self::PENDING_ROLE) || (bool) $user->status, 403, 'Your CRM account is deactivated.');
                $links = DB::table('workspace_clerk_identities')->where('user_id', $user->id)->lockForUpdate()->get();
                if ($links->isNotEmpty()) {
                    // A different subject in the same instance must never replace an existing link.
                    abort_if($links->contains('issuer', $this->issuer()), 403, 'This CRM account is already linked to another Clerk identity.');
                    $from = config('workspace.clerk.migration_from');
                    $until = config('workspace.clerk.migration_until');
                    $allowed = is_string($until) && strtotime($until) !== false && strtotime($until) > time()
                        && config('workspace.clerk.migration_to') === $this->issuer()
                        && is_string($from) && $from !== $this->issuer()
                        && $links->contains('issuer', $from);
                    abort_unless($allowed, 403, 'This CRM account is linked to a different Clerk application. Contact your administrator.');
                }
                DB::table('workspace_clerk_identities')->insert(['issuer' => $this->issuer(), 'user_id' => $user->id, 'clerk_user_id' => $subject, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $user;
        });

        if ($created) {
            $this->notifyAdmins($user);
        }
        if ($allowPending && ! $user->status && $user->role?->name === self::PENDING_ROLE) {
            return $user;
        }
        if (! $user->status && $user->role?->name === self::PENDING_ROLE) {
            abort(403, 'Your account is created. An admin needs to approve it before you can sign in; you can sign in as soon as they do.');
        }
        abort_unless((bool) $user->status, 403, 'Your CRM account is deactivated.');

        return $user;
    }

    /** The no-permission role that website sign-ups wait in. */
    protected function pendingRole()
    {
        return app(RoleRepository::class)->getModel()->newQuery()->firstOrCreate(
            ['name' => self::PENDING_ROLE],
            ['description' => 'Signed up from the website and waiting for an admin to approve them.', 'permission_type' => 'custom', 'permissions' => []],
        );
    }

    protected function notifyAdmins($user): void
    {
        $admins = UserProxy::modelClass()::query()->where('status', 1)->whereHas('role', fn ($query) => $query->where('permission_type', 'all'))->get();
        foreach ($admins as $admin) {
            app(Notifier::class)->send($admin, 'signup_requested', ['name' => $user->name, 'email' => $user->email], route('admin.workspace.settings.team.index'), null);
        }
    }

    public function sessionActive(string $sessionId, string $subject): bool
    {
        return Cache::remember('workspace-clerk-session:'.hash('sha256', $this->issuer().'|'.$sessionId.'|'.$subject), 30, function () use ($sessionId, $subject) {
            $session = $this->api('/sessions/'.rawurlencode($sessionId));
            if (($session['status'] ?? '') !== 'active' || ($session['user_id'] ?? '') !== $subject) {
                return false;
            }
            $user = $this->api('/users/'.rawurlencode($subject));

            return ! ($user['banned'] ?? false) && ! ($user['locked'] ?? false);
        });
    }

    public function revoke(string $sessionId, string $subject = ''): void
    {
        Cache::forget('workspace-clerk-session:'.hash('sha256', $this->issuer().'|'.$sessionId.'|'.$subject));
        Http::withToken($this->settings()['secret_key'])->timeout(10)->post('https://api.clerk.com/v1/sessions/'.rawurlencode($sessionId).'/revoke')->throw();
    }
}
