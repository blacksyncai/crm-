<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;
use Webkul\User\Repositories\RoleRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Mail\InvitationMail;
use Webkul\Workspace\Repositories\InvitationRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * Team members and invitations.
 *
 * Role and data-scope assignment follow the same ceilings as Krayin's user
 * settings: only full administrators grant any role; everyone else may grant
 * roles and scopes no wider than their own.
 */
class TeamController extends Controller
{
    protected const SCOPE_RANK = ['individual' => 0, 'group' => 1, 'global' => 2];

    public function __construct(
        protected UserRepository $userRepository,
        protected RoleRepository $roleRepository,
        protected InvitationRepository $invitationRepository
    ) {}

    /**
     * Members and pending invitations.
     */
    public function index(): View
    {
        $users = $this->userRepository->getModel()->newQuery()
            ->with('role')
            ->orderByDesc('status')
            ->orderBy('name')
            ->get();

        $invitations = $this->invitationRepository->getModel()->newQuery()
            ->with(['role', 'inviter'])
            ->whereNull('accepted_at')
            ->latest()
            ->get();

        return view('workspace::settings.team', [
            'users' => $users,
            'businessSetups' => $this->currentUser()->role?->permission_type === 'all' ? app(RecordRepository::class)->getModel()->where('kind', 'onboarding')->whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id') : collect(),
            'invitations' => $invitations,
            'roles' => $this->assignableRoles(),
            'allRoles' => $this->roleRepository->all(),
            'inviteScopes' => array_filter(trans('workspace::app.team.scopes'), fn ($key) => $this->currentUser()->role?->permission_type === 'all' || (self::SCOPE_RANK[$key] ?? 0) <= (self::SCOPE_RANK[$this->currentUser()->view_permission] ?? 0), ARRAY_FILTER_USE_KEY),
            'canManage' => fn ($user) => $this->canManageUser($user),
        ]);
    }

    /**
     * Invite one or more people by email.
     */
    public function invite(): JsonResponse|RedirectResponse
    {
        $data = $this->validate(request(), [
            'emails' => 'required|string|max:5000',
            'role_id' => 'required|integer|exists:roles,id',
            'view_permission' => ['required', Rule::in(array_keys(self::SCOPE_RANK))],
        ]);

        $this->guardRole((int) $data['role_id']);

        $this->guardScope($data['view_permission']);

        $emails = collect(preg_split('/[\s,;]+/', strtolower($data['emails'])))->filter()->unique()->values();

        $invalid = $emails->reject(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL));

        if ($emails->isEmpty() || $invalid->isNotEmpty()) {
            throw ValidationException::withMessages(['emails' => trans('workspace::app.team.errors.invalid-emails', ['emails' => $invalid->implode(', ')])]);
        }

        $existing = $this->userRepository->getModel()->newQuery()->whereIn('email', $emails)->pluck('email');

        if ($existing->isNotEmpty()) {
            throw ValidationException::withMessages(['emails' => trans('workspace::app.team.errors.already-members', ['emails' => $existing->implode(', ')])]);
        }

        $failed = [];

        foreach ($emails as $email) {
            $this->invitationRepository->getModel()->newQuery()->where('email', $email)->whereNull('accepted_at')->delete();

            [$invitation, $token] = $this->createInvitation($email, (int) $data['role_id'], $data['view_permission']);

            if (! $this->sendInvitation($invitation, $token)) {
                $failed[] = $email;
            }
        }

        $message = $failed
            ? trans('workspace::app.team.invited-mail-failed', ['count' => $emails->count(), 'emails' => implode(', ', $failed)])
            : trans('workspace::app.team.invited', ['count' => $emails->count()]);

        return $this->done($message, ! empty($failed));
    }

    /**
     * Send a fresh link for a pending invitation.
     */
    public function resend(int $id): JsonResponse|RedirectResponse
    {
        $invitation = $this->invitationRepository->findOrFail($id);

        abort_if($invitation->accepted_at, 404);

        $this->guardRole($invitation->role_id);

        $token = Str::random(48);

        $invitation->update([
            'token' => hash('sha256', $token),
            'expires_at' => now()->addDays((int) config('workspace.invitations.expires_days', 7)),
        ]);

        $sent = $this->sendInvitation($invitation, $token);

        return $this->done($sent
            ? trans('workspace::app.team.resent', ['email' => $invitation->email])
            : trans('workspace::app.team.invited-mail-failed', ['count' => 1, 'emails' => $invitation->email]), ! $sent);
    }

    /**
     * The invitation link, for sharing by hand when email is not set up.
     */
    public function link(int $id): JsonResponse
    {
        $invitation = $this->invitationRepository->findOrFail($id);

        abort_if($invitation->accepted_at, 404);

        $this->guardRole($invitation->role_id);

        $token = Str::random(48);

        $invitation->update([
            'token' => hash('sha256', $token),
            'expires_at' => now()->addDays((int) config('workspace.invitations.expires_days', 7)),
        ]);

        return response()->json([
            'url' => route('admin.workspace.join.show', ['token' => $token] + app(Tenancy::class)->query()),
            'message' => trans('workspace::app.team.link-copied'),
        ]);
    }

    /**
     * Withdraw a pending invitation.
     */
    public function revoke(int $id): JsonResponse|RedirectResponse
    {
        $invitation = $this->invitationRepository->findOrFail($id);

        abort_if($invitation->accepted_at, 404);

        $this->guardRole($invitation->role_id);

        $invitation->delete();

        return $this->done(trans('workspace::app.team.revoked', ['email' => $invitation->email]));
    }

    /**
     * Change a member's role, data scope or active status.
     */
    public function update(int $id): JsonResponse|RedirectResponse
    {
        $user = $this->userRepository->with('role')->findOrFail($id);

        $data = $this->validate(request(), [
            'role_id' => 'sometimes|integer|exists:roles,id',
            'view_permission' => ['sometimes', Rule::in(array_keys(self::SCOPE_RANK))],
            'status' => 'sometimes|boolean',
        ]);

        if ($user->id === $this->currentUser()->id) {
            throw ValidationException::withMessages(['status' => trans('workspace::app.team.errors.self')]);
        }

        if (! $this->canManageUser($user)) {
            abort(401, trans('admin::app.errors.user-exceeds-own'));
        }

        if (isset($data['role_id']) && (int) $data['role_id'] !== (int) $user->role_id) {
            $this->guardRole((int) $data['role_id']);
        }

        if (isset($data['view_permission']) && $data['view_permission'] !== $user->view_permission) {
            $this->guardScope($data['view_permission'], $user->view_permission);
        }

        if (isset($data['status']) && ! $data['status'] && $user->role?->permission_type === 'all') {
            $activeAdmins = $this->userRepository->getModel()->newQuery()
                ->where('status', 1)
                ->whereHas('role', fn ($query) => $query->where('permission_type', 'all'))
                ->count();

            if ($activeAdmins <= 1) {
                throw ValidationException::withMessages(['status' => trans('workspace::app.team.errors.last-admin')]);
            }
        }

        $user->update(array_intersect_key($data, array_flip(['role_id', 'view_permission', 'status'])));

        return $this->done(trans('workspace::app.team.member-updated', ['name' => $user->name]));
    }

    /**
     * Store an invitation; returns it with its plain token.
     */
    protected function createInvitation(string $email, int $roleId, string $scope): array
    {
        $token = Str::random(48);

        $invitation = $this->invitationRepository->create([
            'email' => $email,
            'role_id' => $roleId,
            'view_permission' => $scope,
            'token' => hash('sha256', $token),
            'invited_by' => $this->currentUser()->id,
            'expires_at' => now()->addDays((int) config('workspace.invitations.expires_days', 7)),
        ]);

        return [$invitation, $token];
    }

    /**
     * Email an invitation link; false when mail could not be sent.
     */
    protected function sendInvitation($invitation, string $token): bool
    {
        try {
            Mail::send(new InvitationMail($invitation, route('admin.workspace.join.show', ['token' => $token] + app(Tenancy::class)->query()), $this->currentUser()->name));

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * Roles the signed-in user may hand out.
     */
    protected function assignableRoles()
    {
        return $this->roleRepository->all()->filter(fn ($role) => $this->mayAssignRole($role))->values();
    }

    /**
     * Whether the signed-in user may hand out a role.
     */
    protected function mayAssignRole($role): bool
    {
        $authUser = $this->currentUser();

        if ($authUser->role?->permission_type === 'all') {
            return true;
        }

        return $role
            && $role->permission_type !== 'all'
            && empty(array_diff($role->permissions ?? [], $authUser->role?->permissions ?? []));
    }

    /**
     * Abort unless the signed-in user may hand out a role.
     */
    protected function guardRole(int $roleId): void
    {
        if (! $this->mayAssignRole($this->roleRepository->find($roleId))) {
            abort(401, trans('admin::app.errors.role-exceeds-own'));
        }
    }

    /**
     * Abort when a data scope is wider than the signed-in user's own (or the member's current one).
     */
    protected function guardScope(string $scope, ?string $currentScope = null): void
    {
        $authUser = $this->currentUser();

        if ($authUser->role?->permission_type === 'all') {
            return;
        }

        $ceiling = max(self::SCOPE_RANK[$authUser->view_permission] ?? 0, self::SCOPE_RANK[$currentScope] ?? 0);

        if ((self::SCOPE_RANK[$scope] ?? 0) > $ceiling) {
            abort(401, trans('admin::app.errors.scope-exceeds-own'));
        }
    }

    /**
     * Whether the signed-in user may change a member (same rules as Krayin's user settings).
     */
    protected function canManageUser($targetUser): bool
    {
        $authUser = $this->currentUser();

        if ($authUser->role?->permission_type === 'all') {
            return true;
        }

        if ($targetUser->id === $authUser->id || $targetUser->role?->permission_type === 'all') {
            return false;
        }

        if (! empty(array_diff($targetUser->role?->permissions ?? [], $authUser->role?->permissions ?? []))) {
            return false;
        }

        if ((self::SCOPE_RANK[$targetUser->view_permission] ?? 0) > (self::SCOPE_RANK[$authUser->view_permission] ?? 0)) {
            return false;
        }

        $userIds = bouncer()->getAuthorizedUserIds();

        return $userIds === null
            || in_array($targetUser->id, $userIds)
            || in_array($targetUser->created_by, $userIds);
    }

    /**
     * Respond to the page's ajax forms or a plain form post.
     */
    protected function done(string $message, bool $warning = false): JsonResponse|RedirectResponse
    {
        if (request()->wantsJson()) {
            return response()->json(['message' => $message, 'warning' => $warning]);
        }

        session()->flash($warning ? 'warning' : 'success', $message);

        return redirect()->route('admin.workspace.settings.team.index');
    }
}
