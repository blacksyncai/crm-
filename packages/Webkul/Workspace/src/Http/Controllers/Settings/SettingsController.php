<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;
use Webkul\Workspace\Ai\Assistant;
use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Repositories\IntegrationRepository;

class SettingsController extends Controller
{
    /**
     * Open the first settings page the user may see.
     */
    public function index(): RedirectResponse
    {
        foreach ([
            'workspace.settings' => 'admin.workspace.settings.general',
            'workspace.team' => 'admin.workspace.settings.team.index',
        ] as $permission => $route) {
            if (bouncer()->hasPermission($permission)) {
                return redirect()->route($route);
            }
        }

        return redirect()->route('admin.workspace.settings.notifications.edit');
    }

    /**
     * Email and AI status.
     */
    public function general(Assistant $assistant, IntegrationRepository $integrations): View
    {
        return view('workspace::settings.general', [
            'integrationCount' => $integrations->getModel()->newQuery()->count(),
            'failedIntegrations' => $integrations->getModel()->newQuery()->where('status', 'failed')->count(),
            'aiEnabled' => $assistant->available(),
            'aiModel' => config('workspace.ai.model'),
            'resendEnabled' => (bool) config('workspace.resend.key'),
            'mailer' => config('mail.default'),
            'mailEnabled' => Notifier::mailEnabled(),
            'fromAddress' => config('mail.from.address'),
            'fromName' => config('mail.from.name'),
            'queue' => config('queue.default'),
        ]);
    }

    /**
     * Send a test email to the signed-in user.
     */
    public function testEmail(): JsonResponse
    {
        if (! Notifier::mailEnabled()) {
            return response()->json(['message' => trans('workspace::app.settings.general.email-missing')], 422);
        }

        $user = $this->currentUser();

        try {
            Mail::raw(trans('workspace::app.settings.general.test-body', ['app' => config('app.name')]), function ($message) use ($user) {
                $message->to($user->email, $user->name)->subject(trans('workspace::app.settings.general.test-subject', ['app' => config('app.name')]));
            });
        } catch (Throwable $exception) {
            return response()->json([
                'message' => trans('workspace::app.settings.general.test-failed', ['error' => mb_substr($exception->getMessage(), 0, 300)]),
            ], 422);
        }

        return response()->json(['message' => trans('workspace::app.settings.general.test-sent', ['email' => $user->email])]);
    }
}
