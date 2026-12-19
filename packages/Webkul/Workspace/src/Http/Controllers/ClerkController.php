<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Throwable;
use Webkul\Workspace\Http\Middleware\ResumeMcpApproval;
use Webkul\Workspace\Repositories\InvitationRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\ClerkAuth;
use Webkul\Workspace\Tenancy\Tenancy;
use Webkul\Workspace\Tenancy\TenantSession;

class ClerkController extends Controller
{
    public function __construct(protected ClerkAuth $clerk) {}

    public function login()
    {
        abort_unless($this->clerk->configured(), 503, 'Clerk keys have not been configured yet. Use your existing CRM login.');

        return view('workspace::auth.clerk', ['publishableKey' => $this->clerk->settings()['publishable_key'], 'issuer' => $this->clerk->issuer(), 'logout' => false, 'mode' => request()->boolean('signup') ? 'signup' : 'login']);
    }

    public function exchange()
    {
        abort_unless($this->clerk->configured(), 503);
        $data = request()->validate(['token' => 'required|string|max:16000']);
        try {
            $claims = $this->clerk->verify($data['token']);
        } catch (Throwable $exception) {
            $reason = match ($exception->getMessage()) {
                'Complete your Clerk account setup before entering the CRM.' => 'setup_required',
                'Clerk session belongs to a different application.' => 'application_mismatch',
                'Clerk session is no longer active.' => 'session_inactive',
                'Invalid Clerk session.' => 'invalid_session',
                default => 'verification_failed',
            };
            logger()->warning('Clerk sign-in verification failed', ['exception' => get_class($exception), 'reason' => $reason, 'configured_origin' => rtrim((string) config('app.url'), '/')]);

            return response()->json(['message' => $reason === 'setup_required' ? 'Complete your Clerk account setup before entering the CRM.' : 'Clerk could not verify this sign-in. Please sign in again.', 'reason' => $reason], 401);
        }
        // Members of a self-serve workspace sign in to that workspace's own database.
        $tenancy = app(Tenancy::class);
        $remote = $this->clerk->api('/users/'.rawurlencode($claims['sub']));
        $email = collect($remote['email_addresses'] ?? [])->firstWhere('id', $remote['primary_email_address_id'] ?? '')['email_address'] ?? null;
        $tenant = $email ? $tenancy->forEmail($email) : null;
        if ($tenant) {
            abort_if(in_array($tenant->status, ['suspended', 'deleted']), 403, 'This workspace is suspended. Contact BlackSync support.');
            if (auth()->guard('user')->check() && session(TenantSession::KEY) !== $tenant->slug) {
                return response()->json(['message' => 'Sign out of the current CRM account before signing in to another workspace.'], 409);
            }
            if (! $tenant->ready_at) {
                request()->session()->regenerate();
                session()->put(['onboarding.identity' => ['issuer' => $this->clerk->issuer(), 'subject' => $claims['sub'], 'sid' => $claims['sid'], 'expires' => time() + 3600], 'onboarding.tenant' => $tenant->id]);

                return response()->json(['url' => route('admin.workspace.onboarding.setup')]);
            }
            // A sign-up that never opened its finished workspace leaves a pending main-CRM account behind.
            $pending = $tenancy->central()->table('users')->whereRaw('LOWER(email) = ?', [strtolower($email)])->where('status', 0)->value('id');
            if ($pending) {
                $tenancy->central()->table('workspace_clerk_identities')->where('user_id', $pending)->delete();
                $tenancy->central()->table('workspace_records')->where('kind', 'onboarding')->where('user_id', $pending)->delete();
                $tenancy->central()->table('users')->where('id', $pending)->where('status', 0)->delete();
            }
            $tenancy->activate($tenant);
        }
        $user = $this->clerk->resolveUser($claims['sub'], true);
        if (! $user->status) {
            abort_if(auth()->guard('user')->check(), 409, 'Sign out before setting up a different account.');
            request()->session()->regenerate();
            session()->put('onboarding.identity', ['issuer' => $this->clerk->issuer(), 'subject' => $claims['sub'], 'sid' => $claims['sid'], 'expires' => time() + 3600]);

            return response()->json(['url' => route('admin.workspace.onboarding.show')]);
        }
        if (auth()->guard('user')->check() && auth()->guard('user')->id() !== $user->id) {
            return response()->json(['message' => 'Sign out of the current CRM account before connecting a different Clerk account.'], 409);
        }
        Auth::guard('user')->login($user);
        request()->session()->regenerate();
        request()->session()->put(['clerk.session_id' => $claims['sid'], 'clerk.subject' => $claims['sub'], 'clerk.issuer' => $this->clerk->issuer()]);

        $resume = request()->session()->pull(ResumeMcpApproval::KEY);
        $url = is_string($resume) && str_starts_with($resume, route('admin.workspace.mcp.authorize').'?') ? $resume : (bouncer()->hasPermission('dashboard') ? route('admin.dashboard.index') : route('admin.workspace.inbox.index'));

        if (! $resume && app(InvitationRepository::class)->getModel()->where('user_id', $user->id)->whereNotNull('accepted_at')->exists() && ! app(RecordRepository::class)->getModel()->where('kind', 'onboarding')->where('user_id', $user->id)->exists()) {
            $url = route('admin.workspace.onboarding.show');
        }

        return response()->json(['url' => $url]);
    }

    public function logout()
    {
        $settings = $this->clerk->settings();
        if (($sessionId = session('clerk.session_id')) && $this->clerk->configured() && (session('clerk.issuer') === $this->clerk->issuer() || (! session('clerk.issuer') && (! config('workspace.clerk.migration_from') || config('workspace.clerk.migration_from') === $this->clerk->issuer())))) {
            try {
                $this->clerk->revoke($sessionId, (string) session('clerk.subject'));
            } catch (Throwable $exception) {
                report($exception);
            }
        }
        Auth::guard('user')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return $this->clerk->configured() ? response()->view('workspace::auth.clerk', ['publishableKey' => $settings['publishable_key'], 'issuer' => $this->clerk->issuer(), 'logout' => true]) : redirect()->route('admin.session.create');
    }

    public function account()
    {
        abort_unless($this->clerk->configured(), 503);

        return view('workspace::auth.clerk', ['publishableKey' => $this->clerk->settings()['publishable_key'], 'issuer' => $this->clerk->issuer(), 'logout' => false, 'mode' => 'account']);
    }

    public function settings()
    {
        abort_unless(bouncer()->hasPermission('workspace.settings'), 403);

        return view('workspace::settings.clerk', ['connected' => $this->clerk->configured(), 'publishableKey' => $this->clerk->settings()['publishable_key']]);
    }
}
