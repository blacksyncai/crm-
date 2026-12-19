<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Repositories\InvitationRepository;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * Public pages where an invitee sets up their account.
 */
class InvitationController extends Controller
{
    public function __construct(
        protected InvitationRepository $invitationRepository,
        protected UserRepository $userRepository,
        protected Notifier $notifier
    ) {}

    /**
     * The sign-up form for an invitation.
     */
    public function show(string $token): View
    {
        $invitation = $this->find($token);

        return view('workspace::invitations.accept', [
            'invitation' => $invitation,
            'token' => $token,
            'valid' => $invitation?->isPending() && ! $this->userRepository->findOneByField('email', $invitation->email),
        ]);
    }

    /**
     * Create the invitee's account and sign them in.
     */
    public function accept(string $token): RedirectResponse
    {
        $invitation = $this->find($token);

        if (! $invitation?->isPending()) {
            return redirect()->route('admin.workspace.join.show', ['token' => $token] + app(Tenancy::class)->query());
        }

        $data = $this->validate(request(), [
            'name' => 'required|string|max:100',
            'password' => 'required|string|min:8|max:100|confirmed',
        ]);

        if ($this->userRepository->findOneByField('email', $invitation->email)) {
            return redirect()->route('admin.session.create')->with('warning', trans('workspace::app.team.join.already-member'));
        }

        $user = DB::transaction(function () use ($invitation, $data) {
            Event::dispatch('settings.user.create.before');

            $user = $this->userRepository->create([
                'name' => $data['name'],
                'email' => $invitation->email,
                'password' => Hash::make($data['password']),
                'role_id' => $invitation->role_id,
                'view_permission' => $invitation->view_permission,
                'status' => 1,
                'created_by' => $invitation->invited_by,
            ]);

            Event::dispatch('settings.user.create.after', $user);

            $invitation->update(['accepted_at' => now(), 'user_id' => $user->id]);

            return $user;
        });

        if ($invitation->invited_by) {
            $this->notifier->send($invitation->invited_by, 'invite_accepted', ['name' => $user->name], route('admin.workspace.settings.team.index'), $user->id);
        }

        auth()->guard('user')->login($user);

        request()->session()->regenerate();

        session()->flash('success', trans('workspace::app.team.join.welcome', ['app' => config('app.name')]));

        return redirect()->route('admin.workspace.onboarding.show');
    }

    /**
     * The invitation for a plain token.
     */
    protected function find(string $token)
    {
        if (strlen($token) < 20 || strlen($token) > 100) {
            return null;
        }

        return $this->invitationRepository->getModel()->newQuery()
            ->with(['role', 'inviter'])
            ->where('token', hash('sha256', $token))
            ->first();
    }
}
