<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\ClerkAuth;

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
            'goal' => ['required', Rule::in(['outbound', 'inbound', 'both'])],
        ]);
        if ($data['industry'] !== 'other') {
            $data['custom_industry'] = null;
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
