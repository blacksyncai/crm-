<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Email\Models\Email;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Mail\InvitationMail;
use Webkul\Workspace\Mail\OutboundEmail;
use Webkul\Workspace\Models\AiBrief;
use Webkul\Workspace\Models\Invitation;
use Webkul\Workspace\Models\NotificationSetting;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Notifications\WorkspaceNotification;

uses(DatabaseTransactions::class);

beforeEach(fn () => test()->withoutMiddleware(ThrottleRequests::class));

function platformRole(array $permissions, string $type = 'custom'): Role
{
    return Role::create([
        'name' => 'role-'.uniqid(),
        'description' => 'test',
        'permission_type' => $type,
        'permissions' => $type === 'all' ? null : $permissions,
    ]);
}

function platformUser(?Role $role = null, string $scope = 'global'): User
{
    return User::create([
        'name' => 'Member '.uniqid(),
        'email' => uniqid('member-').'@example.test',
        'password' => Hash::make('password'),
        'status' => 1,
        'view_permission' => $scope,
        'role_id' => ($role ?? platformRole([], 'all'))->id,
    ]);
}

function platformCompany(User $owner): array
{
    $pipeline = securityTestPipeline();

    $organization = Organization::create(['name' => 'Platform Co '.uniqid(), 'user_id' => $owner->id]);

    $person = Person::create([
        'name' => 'Platform Contact',
        'emails' => [['value' => uniqid('contact-').'@example.test', 'label' => 'work']],
        'organization_id' => $organization->id,
        'user_id' => $owner->id,
    ]);

    $lead = Lead::create([
        'title' => 'Platform Deal '.uniqid(),
        'lead_value' => 1000,
        'user_id' => $owner->id,
        'person_id' => $person->id,
        'lead_pipeline_id' => $pipeline->id,
        'lead_pipeline_stage_id' => $pipeline->stages()->where('code', '!=', 'won')->where('code', '!=', 'lost')->value('id'),
        'lead_source_id' => DB::table('lead_sources')->value('id'),
        'lead_type_id' => DB::table('lead_types')->value('id'),
    ]);

    return [$organization, $person, $lead];
}

function notificationsFor(User $user, ?string $action = null)
{
    return DB::table('notifications')
        ->where('user_id', $user->id)
        ->where('entity_type', 'workspace')
        ->when($action, fn ($query) => $query->where('action', $action))
        ->orderBy('id')
        ->get();
}

/*
 * Notifications.
 */

it('notifies a teammate when a company and opportunity are assigned to them, but not the person assigning', function () {
    $rep = platformUser();
    // The admin's existing notifications don't matter: only new ones would mean the assigner was told.
    $adminBefore = notificationsFor(getDefaultAdmin())->count();

    test()->actingAs(getDefaultAdmin(), 'user');

    [$organization, , $lead] = platformCompany($rep);

    expect(notificationsFor($rep, 'lead_created')->pluck('description')->all())->toBe([null])
        ->and(notificationsFor($rep, 'lead_created')->first()->title)->toContain($organization->name)
        ->and(notificationsFor($rep, 'lead_created')->first()->route)->toBe(route('admin.workspace.leads.view', $organization->id))
        ->and(notificationsFor($rep, 'opportunity_assigned')->first()->title)->toContain($lead->title)
        ->and(notificationsFor($rep)->first()->causer_id)->toBe(getDefaultAdmin()->id);

    expect(notificationsFor(getDefaultAdmin())->count())->toBe($adminBefore);

    platformCompany(getDefaultAdmin());

    expect(notificationsFor(getDefaultAdmin())->count())->toBe($adminBefore);
});

it('tells the owner when a deal is won', function () {
    $rep = platformUser();

    test()->actingAs(getDefaultAdmin(), 'user');

    [, , $lead] = platformCompany($rep);

    $lead->update(['lead_pipeline_stage_id' => $lead->pipeline->stages()->where('code', 'won')->value('id')]);

    expect(notificationsFor($rep, 'deal_won')->count())->toBe(1);
});

it('respects muted notification types', function () {
    $rep = platformUser();

    NotificationSetting::create(['user_id' => $rep->id, 'email_enabled' => false, 'muted_types' => ['lead_assigned']]);

    test()->actingAs(getDefaultAdmin(), 'user');

    platformCompany($rep);

    expect(notificationsFor($rep, 'lead_assigned')->count())->toBe(0)
        ->and(notificationsFor($rep, 'opportunity_assigned')->count())->toBe(1);
});

it('emails notifications when email is configured and the member has not opted out', function () {
    Notification::fake();

    config(['workspace.notifications.email' => true]);

    $rep = platformUser();

    $quiet = platformUser();

    NotificationSetting::create(['user_id' => $quiet->id, 'email_enabled' => false, 'muted_types' => []]);

    test()->actingAs(getDefaultAdmin(), 'user');

    app(Notifier::class)->send($rep, 'lead_created', ['name' => 'Acme']);
    app(Notifier::class)->send($quiet, 'lead_created', ['name' => 'Acme']);

    Notification::assertSentTo($rep, WorkspaceNotification::class);
    Notification::assertNotSentTo($quiet, WorkspaceNotification::class);

    expect(notificationsFor($quiet, 'lead_created')->count())->toBe(1);
});

it('serves the bell feed and marks notifications read', function () {
    $rep = platformUser();

    test()->actingAs(getDefaultAdmin(), 'user');

    platformCompany($rep);

    $response = test()->actingAs($rep, 'user')
        ->getJson(route('admin.workspace.notifications.index'))
        ->assertOk()
        ->assertJsonPath('unread', 2);

    expect($response->json('items.0.type'))->toBe('opportunity_assigned');

    test()->getJson(route('admin.workspace.notifications.count'))->assertOk()->assertJsonPath('unread', 2);

    $first = notificationsFor($rep)->first();

    test()->get(route('admin.workspace.notifications.read', $first->id))
        ->assertRedirect($first->route);

    test()->getJson(route('admin.workspace.notifications.count'))->assertJsonPath('unread', 1);

    test()->postJson(route('admin.workspace.notifications.read_all'))->assertOk();

    test()->getJson(route('admin.workspace.notifications.count'))->assertJsonPath('unread', 0);

    test()->get(route('admin.workspace.notifications.index'))->assertOk()->assertSee('Platform Co');
});

it('does not let one member read another member\'s notifications', function () {
    $rep = platformUser();

    test()->actingAs(getDefaultAdmin(), 'user');

    platformCompany($rep);

    $notification = notificationsFor($rep)->first();

    test()->actingAs(platformUser(), 'user')
        ->postJson(route('admin.workspace.notifications.read', $notification->id))
        ->assertNotFound();

    expect((bool) DB::table('notifications')->where('id', $notification->id)->value('is_read'))->toBeFalse();
});

it('saves notification preferences', function () {
    $rep = platformUser();

    test()->actingAs($rep, 'user')
        ->get(route('admin.workspace.settings.notifications.edit'))
        ->assertOk();

    test()->put(route('admin.workspace.settings.notifications.update'), [
        'email_enabled' => '0',
        'types' => ['lead_assigned' => '0', 'task_due' => '1'],
    ])->assertRedirect();

    $setting = NotificationSetting::find($rep->id);

    expect($setting->email_enabled)->toBeFalsy()
        ->and($setting->muted_types)->toContain('lead_assigned')
        ->and($setting->muted_types)->not->toContain('task_due');
});

it('reminds people once about tasks that are coming due', function () {
    $rep = platformUser();

    test()->actingAs(getDefaultAdmin(), 'user');

    $task = Activity::create([
        'title' => 'Call back '.uniqid(),
        'type' => 'call',
        'is_done' => 0,
        'user_id' => $rep->id,
        'schedule_from' => now()->addMinutes(5),
        'schedule_to' => now()->addMinutes(35),
    ]);

    Activity::create([
        'title' => 'Far away',
        'type' => 'call',
        'is_done' => 0,
        'user_id' => $rep->id,
        'schedule_from' => now()->addDays(3),
        'schedule_to' => now()->addDays(3),
    ]);

    auth()->guard('user')->logout();

    Artisan::call('workspace:remind');
    Artisan::call('workspace:remind');

    expect(notificationsFor($rep, 'task_due')->count())->toBe(1)
        ->and(notificationsFor($rep, 'task_due')->first()->title)->toContain($task->title);
});

/*
 * Team and invitations.
 */

it('invites teammates by email and lets them join', function () {
    Mail::fake();

    $role = platformRole(['workspace', 'workspace.edit']);

    $email = uniqid('new-').'@example.test';

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.settings.team.invite'), [
            'emails' => $email.', bad-address',
            'role_id' => $role->id,
            'view_permission' => 'individual',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('emails');

    test()->postJson(route('admin.workspace.settings.team.invite'), [
        'emails' => strtoupper($email),
        'role_id' => $role->id,
        'view_permission' => 'individual',
    ])->assertOk();

    $url = null;

    Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use ($email, &$url) {
        $url = $mail->url;

        return $mail->build()->hasTo($email);
    });

    $invitation = Invitation::where('email', $email)->firstOrFail();

    $token = basename($url);

    expect($invitation->token)->toBe(hash('sha256', $token));

    test()->get(route('admin.workspace.settings.team.index'))->assertOk()->assertSee($email);

    auth()->guard('user')->logout();

    test()->get(route('admin.workspace.join.show', $token))->assertOk()->assertSee($email);

    test()->post(route('admin.workspace.join.accept', $token), [
        'name' => 'New Person',
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertSessionHasErrors('password');

    test()->post(route('admin.workspace.join.accept', $token), [
        'name' => 'New Person',
        'password' => 'a-strong-password',
        'password_confirmation' => 'a-strong-password',
    ])->assertRedirect(route('admin.workspace.onboarding.show'));

    $user = User::where('email', $email)->firstOrFail();

    expect($user->role_id)->toBe($role->id)
        ->and($user->view_permission)->toBe('individual')
        ->and(Hash::check('a-strong-password', $user->password))->toBeTrue()
        ->and(auth()->guard('user')->id())->toBe($user->id)
        ->and($invitation->fresh()->accepted_at)->not->toBeNull()
        ->and(notificationsFor(getDefaultAdmin(), 'invite_accepted')->count())->toBe(1);

    auth()->guard('user')->logout();

    test()->post(route('admin.workspace.join.accept', $token), [
        'name' => 'Again',
        'password' => 'a-strong-password',
        'password_confirmation' => 'a-strong-password',
    ])->assertRedirect(route('admin.workspace.join.show', $token));

    expect(User::where('email', $email)->count())->toBe(1);
});

it('refuses expired and unknown invitation links', function () {
    $token = 'expired-token-'.uniqid();

    Invitation::create([
        'email' => uniqid().'@example.test',
        'role_id' => platformRole(['workspace'])->id,
        'view_permission' => 'individual',
        'token' => hash('sha256', $token),
        'invited_by' => getDefaultAdmin()->id,
        'expires_at' => now()->subDay(),
    ]);

    test()->post(route('admin.workspace.join.accept', $token), [
        'name' => 'Late',
        'password' => 'a-strong-password',
        'password_confirmation' => 'a-strong-password',
    ])->assertRedirect(route('admin.workspace.join.show', $token));

    test()->get(route('admin.workspace.join.show', 'nope'))->assertOk();

    expect(User::where('name', 'Late')->exists())->toBeFalse();
});

it('gives back a shareable invitation link and can revoke it', function () {
    Mail::fake();

    test()->actingAs(getDefaultAdmin(), 'user');

    $invitation = Invitation::create([
        'email' => uniqid().'@example.test',
        'role_id' => platformRole(['workspace'])->id,
        'view_permission' => 'individual',
        'token' => hash('sha256', 'x'),
        'invited_by' => getDefaultAdmin()->id,
        'expires_at' => now()->addDay(),
    ]);

    $url = test()->postJson(route('admin.workspace.settings.team.link', $invitation->id))->assertOk()->json('url');

    expect($invitation->fresh()->token)->toBe(hash('sha256', basename($url)));

    test()->postJson(route('admin.workspace.settings.team.resend', $invitation->id))->assertOk();

    Mail::assertSent(InvitationMail::class);

    test()->deleteJson(route('admin.workspace.settings.team.revoke', $invitation->id))->assertOk();

    expect(Invitation::find($invitation->id))->toBeNull();
});

it('does not let a team manager hand out more access than they have', function () {
    Mail::fake();

    $manager = platformUser(platformRole(['workspace', 'workspace.team']), 'group');

    test()->actingAs($manager, 'user')
        ->postJson(route('admin.workspace.settings.team.invite'), [
            'emails' => uniqid().'@example.test',
            'role_id' => platformRole([], 'all')->id,
            'view_permission' => 'individual',
        ])
        ->assertUnauthorized();

    test()->postJson(route('admin.workspace.settings.team.invite'), [
        'emails' => uniqid().'@example.test',
        'role_id' => platformRole(['workspace', 'workspace.settings'])->id,
        'view_permission' => 'individual',
    ])->assertUnauthorized();

    test()->postJson(route('admin.workspace.settings.team.invite'), [
        'emails' => uniqid().'@example.test',
        'role_id' => platformRole(['workspace'])->id,
        'view_permission' => 'global',
    ])->assertUnauthorized();

    test()->postJson(route('admin.workspace.settings.team.invite'), [
        'emails' => uniqid().'@example.test',
        'role_id' => platformRole(['workspace'])->id,
        'view_permission' => 'individual',
    ])->assertOk();

    test()->putJson(route('admin.workspace.settings.team.update', getDefaultAdmin()->id), ['status' => 0])->assertUnauthorized();

    expect(getDefaultAdmin()->fresh()->status)->toBeTruthy();

    test()->actingAs(platformUser(platformRole(['workspace'])), 'user')
        ->get(route('admin.workspace.settings.team.index'))
        ->assertUnauthorized();
});

it('updates members but never the signed-in user or the last admin', function () {
    $member = platformUser(platformRole(['workspace']), 'individual');

    $role = platformRole(['workspace', 'workspace.edit']);

    test()->actingAs(getDefaultAdmin(), 'user')
        ->putJson(route('admin.workspace.settings.team.update', $member->id), ['role_id' => $role->id, 'view_permission' => 'group', 'status' => 0])
        ->assertOk();

    expect($member->fresh())
        ->role_id->toBe($role->id)
        ->view_permission->toBe('group')
        ->status->toBeFalsy();

    test()->putJson(route('admin.workspace.settings.team.update', getDefaultAdmin()->id), ['status' => 0])
        ->assertUnprocessable();

    $admins = User::where('status', 1)->whereHas('role', fn ($query) => $query->where('permission_type', 'all'))->where('id', '!=', getDefaultAdmin()->id)->get();

    foreach ($admins as $admin) {
        $admin->update(['status' => 0]);
    }

    $other = platformUser(platformRole([], 'all'));

    test()->putJson(route('admin.workspace.settings.team.update', $other->id), ['status' => 0])->assertOk();

    $other->refresh()->update(['status' => 1]);

    test()->actingAs($other, 'user')
        ->putJson(route('admin.workspace.settings.team.update', getDefaultAdmin()->id), ['status' => 0])
        ->assertOk();

    getDefaultAdmin()->update(['status' => 1]);

    $other->update(['status' => 0]);

    test()->actingAs(getDefaultAdmin(), 'user');

    expect(User::where('status', 1)->whereHas('role', fn ($query) => $query->where('permission_type', 'all'))->count())->toBe(1);
});

/*
 * AI.
 */

function fakeMistral(array $content): void
{
    config(['workspace.ai.key' => 'test-mistral']);

    Http::preventStrayRequests();

    Http::fake([
        'api.mistral.ai/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['role' => 'assistant', 'content' => json_encode($content)]]],
        ]),
    ]);
}

it('writes an account brief with Mistral and keeps it', function () {
    fakeMistral([
        'summary' => 'Warm account evaluating the product.',
        'next_steps' => ['Send the proposal'],
        'risks' => ['Budget not confirmed'],
        'temperature' => 'warm',
    ]);

    [$organization] = platformCompany(getDefaultAdmin());

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.ai.brief', $organization->id))
        ->assertOk()
        ->assertJsonPath('brief.temperature', 'warm')
        ->assertJsonPath('brief.next_steps.0', 'Send the proposal');

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-mistral')
        && str_contains($request['messages'][1]['content'], $organization->name));

    expect(AiBrief::find($organization->id)->content['summary'])->toBe('Warm account evaluating the product.');

    test()->get(route('admin.workspace.leads.view', $organization->id))
        ->assertOk()
        ->assertSee('Warm account evaluating the product.');
});

it('drafts and rewrites email copy', function () {
    fakeMistral(['subject' => 'Next steps', 'body' => 'Hi there, following up.', 'text' => 'Polished text.']);

    [$organization, $person] = platformCompany(getDefaultAdmin());

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.ai.draft', $organization->id), ['person_id' => $person->id, 'instruction' => 'follow up'])
        ->assertOk()
        ->assertJsonPath('subject', 'Next steps')
        ->assertJsonPath('body', 'Hi there, following up.');

    test()->postJson(route('admin.workspace.ai.rewrite'), ['text' => 'pls fix', 'mode' => 'formal'])
        ->assertOk()
        ->assertJsonStructure(['text']);
});

it('explains that AI is off when no Mistral key is set', function () {
    config(['workspace.ai.key' => null]);

    Http::preventStrayRequests();

    [$organization] = platformCompany(getDefaultAdmin());

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.ai.brief', $organization->id))
        ->assertUnprocessable()
        ->assertJsonStructure(['message']);
});

it('keeps AI drafting behind edit access and company visibility', function () {
    fakeMistral(['subject' => 'x', 'body' => 'y']);

    [$organization] = platformCompany(getDefaultAdmin());

    test()->actingAs(platformUser(platformRole(['workspace'])), 'user')
        ->postJson(route('admin.workspace.ai.draft', $organization->id))
        ->assertUnauthorized();

    test()->actingAs(platformUser(platformRole(['workspace', 'workspace.edit']), 'individual'), 'user')
        ->postJson(route('admin.workspace.ai.brief', $organization->id))
        ->assertUnauthorized();
});

/*
 * Email.
 */

it('sends an email from a lead and files it under the contact', function () {
    Mail::fake();

    [$organization, $person, $lead] = platformCompany(getDefaultAdmin());

    $to = $person->emails[0]['value'];

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.leads.email', $organization->id), [
            'to' => $to,
            'cc' => 'boss@example.test',
            'subject' => 'Proposal',
            'body' => "Hi,\n\nAttached is the proposal.",
            'person_id' => $person->id,
            'lead_id' => $lead->id,
        ])
        ->assertOk();

    Mail::assertSent(OutboundEmail::class, fn ($mail) => $mail->build()->hasTo($to) && $mail->hasCc('boss@example.test') && $mail->hasReplyTo(getDefaultAdmin()->email));

    $email = Email::where('subject', 'Proposal')->where('person_id', $person->id)->firstOrFail();

    expect($email->folders)->toBe(['sent'])
        ->and($email->lead_id)->toBe($lead->id);

    test()->get(route('admin.workspace.leads.view', $organization->id))->assertOk()->assertSee('Proposal');
});

it('validates outbound email', function () {
    [$organization] = platformCompany(getDefaultAdmin());

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.leads.email', $organization->id), ['to' => 'not-an-email', 'subject' => '', 'body' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to', 'subject', 'body']);
});

/*
 * Settings pages.
 */

it('renders every settings page for an administrator', function (string $route) {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route($route))->assertOk();
})->with([
    'admin.workspace.settings.integrations.index',
    'admin.workspace.settings.team.index',
    'admin.workspace.settings.notifications.edit',
    'admin.workspace.settings.general',
    'admin.workspace.notifications.index',
]);

it('sends a test email', function () {
    config(['workspace.notifications.email' => true]);
    Mail::fake();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.settings.test_email'))
        ->assertOk();
});

it('does not report email delivery when the provider is unconfigured', function () {
    config(['workspace.notifications.email' => null, 'workspace.resend.key' => null]);
    Mail::fake();
    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.settings.test_email'))
        ->assertUnprocessable();
    Mail::assertNothingSent();
});

it('opens workspace setup with connection status', function () {
    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.settings.index'))
        ->assertRedirect(route('admin.workspace.settings.general'));
    test()->get(route('admin.workspace.settings.general'))
        ->assertOk()->assertSee('Make this workspace yours')
        ->assertSee('Connect your CRM');
});
