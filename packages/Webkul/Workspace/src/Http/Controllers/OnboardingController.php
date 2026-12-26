<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\ClerkAuth;
use Webkul\Workspace\Tenancy\Provisioner;
use Webkul\Workspace\Tenancy\ProvisionTenant;
use Webkul\Workspace\Tenancy\Tenancy;

class OnboardingController extends Controller
{
    protected function applicant()
    {
        if ($user = $this->currentUser()) {
            abort_unless((bool) $user->status, 403);

            return $user;
        }
        $identity = session('onboarding.identity');
        abort_unless(is_array($identity) && ($identity['expires'] ?? 0) > time(), 401, 'Sign in again to continue setup.');
        $clerk = app(ClerkAuth::class);
        abort_unless(($identity['issuer'] ?? '') === $clerk->issuer() && $clerk->sessionActive($identity['sid'], $identity['subject']), 401, 'Sign in again to continue setup.');
        $link = DB::table('workspace_clerk_identities')->where('issuer', $identity['issuer'])->where('clerk_user_id', $identity['subject'])->first();
        abort_unless($link, 403);
        $user = app(UserRepository::class)->findOrFail($link->user_id);
        // An approval does not silently turn this restricted setup session into CRM access.
        abort_unless($user->role?->name === ClerkAuth::PENDING_ROLE && ! $user->status, 403, 'Your access changed. Sign in again.');

        return $user;
    }

    /** Waiting page while the new workspace is built; it polls status(). */
    public function setup()
    {
        $this->applicant();
        $tenant = $this->pendingTenant();

        return view('workspace::auth.workspace-setup', ['tenant' => $tenant]);
    }

    public function status()
    {
        $this->applicant();
        $tenant = $this->pendingTenant();
        // Self-heal: a setup job lost to a redeploy or worker restart is queued again.
        if ($tenant->status === 'provisioning' && ! $tenant->ready_at && Carbon::parse($tenant->updated_at)->lt(now()->subMinutes(2))) {
            app(Tenancy::class)->central()->table('workspace_tenants')->where('id', $tenant->id)->update(['updated_at' => now()]);
            ProvisionTenant::dispatch($tenant->id);
        }

        return response()->json(['status' => $tenant->status, 'ready' => (bool) $tenant->ready_at, 'url' => $tenant->ready_at ? route('admin.workspace.onboarding.enter') : null,
            'message' => $tenant->status === 'failed' ? 'Something went wrong setting up your workspace. Our team has been notified.' : null]);
    }

    /** Signs the applicant in to their new workspace and removes the pending main-CRM account. */
    public function enter()
    {
        $user = $this->applicant();
        $identity = session('onboarding.identity');
        $tenancy = app(Tenancy::class);
        $tenant = $this->pendingTenant();
        abort_unless($tenant->ready_at, 409, 'Your workspace is still being set up.');
        abort_unless($tenancy->isMain() && ! $user->status && is_array($identity), 403, 'Sign in again to continue.');
        abort_unless(strtolower($tenant->owner_email) === strtolower($user->email), 403);

        DB::transaction(function () use ($user) {
            DB::table('workspace_clerk_identities')->where('user_id', $user->id)->delete();
            DB::table('workspace_records')->where('kind', 'onboarding')->where('user_id', $user->id)->delete();
            app(UserRepository::class)->getModel()->newQuery()->whereKey($user->id)->where('status', 0)->delete();
        });
        $tenancy->activate($tenant);
        $member = app(ClerkAuth::class)->resolveUser($identity['subject']);
        Auth::guard('user')->login($member);
        request()->session()->regenerate();
        request()->session()->forget(['onboarding.identity', 'onboarding.tenant']);
        request()->session()->put(['clerk.session_id' => $identity['sid'], 'clerk.subject' => $identity['subject'], 'clerk.issuer' => $identity['issuer']]);

        return redirect()->route('admin.workspace.onboarding.show')->with('success', 'Welcome to BlackSync! Your 30-day free trial has started.');
    }

    protected function pendingTenant(): object
    {
        $id = session('onboarding.tenant');
        $tenant = $id ? app(Tenancy::class)->central()->table('workspace_tenants')->find($id) : null;
        abort_unless($tenant, 404, 'Start your free trial from the setup page first.');

        return $tenant;
    }

    public function show()
    {
        $user = $this->applicant();
        $profile = app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'onboarding')->where('user_id', $user->id)->first();

        return view('workspace::auth.onboarding', ['person' => $user, 'profile' => $profile, 'industries' => require __DIR__.'/../../Config/onboarding.php', 'pending' => ! $user->status]);
    }

    public function save()
    {
        $user = $this->applicant();
        $industries = require __DIR__.'/../../Config/onboarding.php';
        $data = request()->validate([
            'business_name' => 'required|string|max:150',
            'industry' => ['required', Rule::in(array_keys($industries))],
            'custom_industry' => 'nullable|required_if:industry,other|string|max:100',
            'team_size' => ['required', Rule::in(['1', '2-5', '6-10', '11+'])],
            'tools' => 'nullable|array|max:6',
            'tools.*' => ['string', Rule::in(['Google Calendar', 'Gmail', 'Outlook', 'Calendly', 'Another CRM', 'CSV / spreadsheet'])],
            'goal' => ['required', Rule::in(['outbound', 'inbound', 'both'])],
        ]);
        if ($data['industry'] !== 'other') {
            $data['custom_industry'] = null;
        }
        if (! $user->status && app(Tenancy::class)->isMain()) {
            // A website sign-up: create the business its own private workspace on a free trial.
            $tenant = app(Tenancy::class)->forEmail($user->email) ?? app(Provisioner::class)->register($data['business_name'], $user->email, $user->name, ['onboarding' => $data]);
            session()->put('onboarding.tenant', $tenant->id);
            if (! $tenant->ready_at) {
                ProvisionTenant::dispatch($tenant->id);
            }

            return redirect()->route('admin.workspace.onboarding.setup');
        }
        DB::transaction(function () use ($user, $data) {
            app(UserRepository::class)->getModel()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            app(RecordRepository::class)->getModel()->newQuery()->updateOrCreate(
                ['kind' => 'onboarding', 'user_id' => $user->id],
                ['title' => $data['business_name'], 'status' => $user->status ? 'complete' : 'pending', 'data' => $data + ['completed_at' => now()->toIso8601String()]],
            );
        });

        return redirect()->route('admin.workspace.onboarding.show')->with('success', $user->status ? 'Your setup is saved. Your recommended pipeline is ready to review below.' : 'Your business setup is saved. An administrator will review your access request.');
    }
}
