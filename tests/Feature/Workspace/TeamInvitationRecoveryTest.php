<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Mail;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Mail\InvitationMail;
use Webkul\Workspace\Models\Invitation;
use Webkul\Workspace\Services\TeamRoles;

uses(DatabaseTransactions::class);

it('renders expired invitation sessions as actionable 419 responses instead of server errors', function () {
    config(['app.debug' => false]);
    $request = Request::create('/admin/workspace/settings/team/invitations', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $response = app(ExceptionHandler::class)->render($request, new TokenMismatchException);
    expect($response->getStatusCode())->toBe(419);
    expect($response->getData(true)['message'])->toContain('session expired');
    expect($response->getData(true)['login_url'])->toBe(route('admin.session.create'));
});

it('provides practical default roles without replacing existing roles or members', function () {
    $admin = getDefaultAdmin();
    $before = $admin->role_id;
    app(TeamRoles::class)->seed();
    app(TeamRoles::class)->seed();
    foreach (['Manager', 'Sales Rep', 'Viewer'] as $name) {
        expect(Role::where('name', $name)->count())->toBe(1);
    }
    expect(Role::where('name', 'Viewer')->first()->permissions)->not->toContain('workspace.edit');
    expect(Role::where('name', 'Sales Rep')->first()->permissions)->toContain('workspace.edit')->not->toContain('workspace.team');
    expect(Role::where('name', 'Manager')->first()->permissions)->toContain('workspace.team')->not->toContain('workspace.settings');
    expect($admin->fresh()->role_id)->toBe($before);
    test()->actingAs($admin, 'user')->get(route('admin.workspace.settings.team.index'))->assertOk()->assertSee('Manager')->assertSee('Sales Rep')->assertSee('Viewer');
});

it('sends a sales rep invitation with the selected access level', function () {
    Mail::fake();
    $admin = getDefaultAdmin();
    $role = Role::where('name', 'Sales Rep')->firstOrFail();
    $email = uniqid().'@example.test';
    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.settings.team.invite'), ['emails' => $email, 'role_id' => $role->id, 'view_permission' => 'individual'])->assertOk();
    $invite = Invitation::where('email', $email)->firstOrFail();
    expect($invite->role_id)->toBe($role->id);
    expect($invite->view_permission)->toBe('individual');
    Mail::assertSent(InvitationMail::class, fn ($mail) => $mail->invitation->email === $email);
});

it('lets managers invite reps but prevents granting administrator access', function () {
    Mail::fake();
    $admin = getDefaultAdmin();
    $managerRole = Role::where('name', 'Manager')->firstOrFail();
    $repRole = Role::where('name', 'Sales Rep')->firstOrFail();
    $manager = User::create(['name' => 'Team manager', 'email' => uniqid().'@example.test', 'password' => bcrypt('password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $managerRole->id]);
    test()->actingAs($manager, 'user')->postJson(route('admin.workspace.settings.team.invite'), ['emails' => uniqid().'@example.test', 'role_id' => $repRole->id, 'view_permission' => 'individual'])->assertOk();
    test()->postJson(route('admin.workspace.settings.team.invite'), ['emails' => uniqid().'@example.test', 'role_id' => $admin->role_id, 'view_permission' => 'global'])->assertUnauthorized();
    Mail::assertSentCount(1);
});

it('keeps viewer members read only and unable to invite teammates', function () {
    Mail::fake();
    $role = Role::where('name', 'Viewer')->firstOrFail();
    $viewer = User::create(['name' => 'Viewer', 'email' => uniqid().'@example.test', 'password' => bcrypt('password'), 'status' => 1, 'view_permission' => 'individual', 'role_id' => $role->id]);
    test()->actingAs($viewer, 'user')->get(route('admin.workspace.leads.index'))->assertOk();
    test()->postJson(route('admin.workspace.activities.store'), ['type' => 'note', 'comment' => 'Should not be created'])->assertUnauthorized();
    test()->postJson(route('admin.workspace.settings.team.invite'), ['emails' => uniqid().'@example.test', 'role_id' => $role->id, 'view_permission' => 'individual'])->assertUnauthorized();
    Mail::assertNothingSent();
});
