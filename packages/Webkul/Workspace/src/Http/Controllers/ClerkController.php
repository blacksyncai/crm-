<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Throwable;
use Webkul\Workspace\Http\Middleware\ResumeMcpApproval;
use Webkul\Workspace\Repositories\InvitationRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\ClerkAuth;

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
