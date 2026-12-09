<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Email\Models\Email;
use Webkul\User\Models\User;
use Webkul\Workspace\Http\Controllers\McpController;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Services\Connections;
use Webkul\Workspace\Services\DashboardMetrics;

uses(DatabaseTransactions::class);

beforeEach(fn () => test()->withoutMiddleware(ThrottleRequests::class));

it('keeps company notes attached when the company has no contact', function () {
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'No contact company', 'user_id' => $user->id]);
    $response = test()->actingAs($user, 'user')->postJson(route('admin.workspace.activities.store'), ['organization_id' => $company->id, 'type' => 'note', 'comment' => 'Important context']);
    $response->assertOk();
    expect(DB::table('workspace_organization_activities')->where('organization_id', $company->id)->count())->toBe(1);
    test()->get(route('admin.workspace.leads.view', $company->id))->assertOk()->assertSee('Important context');
});

it('creates attached tickets and tags without exposing another owners records', function () {
    $user = User::create(['name' => 'Restricted rep', 'email' => uniqid().'@example.test', 'password' => bcrypt('password'), 'status' => 1, 'view_permission' => 'individual', 'role_id' => getDefaultAdmin()->role_id]);
    $company = Organization::create(['name' => 'Owned company', 'user_id' => $user->id]);
    $other = Organization::create(['name' => 'Other company', 'user_id' => getDefaultAdmin()->id]);
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.platform.store', 'ticket'), ['title' => 'Install front desk', 'organization_id' => $company->id])->assertOk();
    test()->putJson(route('admin.workspace.leads.labels', $company->id), ['labels' => 'SMB, Priority, SMB'])->assertOk();
    expect(DB::table('workspace_lead_labels')->where('organization_id', $company->id)->count())->toBe(2);
    test()->postJson(route('admin.workspace.platform.store', 'ticket'), ['title' => 'Wrong company', 'organization_id' => $other->id])->assertUnauthorized();
    test()->get(route('admin.workspace.platform.index', 'ticket'))->assertOk()->assertSee('Install front desk')->assertDontSee('Wrong company');
});

it('encrypts provider credentials and never renders stored secrets', function () {
    $user = getDefaultAdmin();
    app(Connections::class)->saveSettings('plivo', ['auth_id' => 'TESTID', 'auth_token' => 'never-render-secret']);
    $stored = Connection::where('kind', 'settings')->where('provider', 'plivo')->firstOrFail();
    expect($stored->getRawOriginal('credentials'))->not->toContain('never-render-secret');
    expect($stored->toJson())->not->toContain('never-render-secret');
    test()->actingAs($user, 'user')->get(route('admin.workspace.mailboxes.index'))->assertOk()->assertDontSee('never-render-secret');
});

it('challenges unauthenticated MCP calls and limits read keys to read tools', function () {
    test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized()->assertHeader('WWW-Authenticate');
    $user = getDefaultAdmin();
    $controller = app(McpController::class);
    $method = new ReflectionMethod($controller, 'issue');
    $key = $method->invoke($controller, $user->id, ['read'], 'Test read key');
    $result = test()->withToken($key['access_token'])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk();
    $names = collect($result->json('result.tools'))->pluck('name')->all();
    expect($names)->toContain('get_lead')->not->toContain('add_note')->not->toContain('send_email');
});

it('rejects unsigned telephony callbacks and does not call providers without setup', function () {
    Http::fake();
    test()->postJson('/workspace-telephony/calls/1/status', [])->assertForbidden();
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'Calling company', 'user_id' => $user->id]);
    Connection::where('kind', 'settings')->where('provider', 'plivo')->delete();
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.communications.send', $company->id), ['kind' => 'sms', 'to_number' => '+14155551234', 'body' => 'Test', 'request_key' => (string) Str::uuid()])->assertUnprocessable();
    Http::assertNothingSent();
});

it('binds MCP OAuth refresh tokens to their registered client', function () {
    $user = getDefaultAdmin();
    $controller = app(McpController::class);
    $method = new ReflectionMethod($controller, 'issue');
    $key = $method->invoke($controller, $user->id, ['read'], 'OAuth client', null, 3600, 'registered-client');
    test()->postJson('/workspace-mcp/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $key['refresh_token'], 'client_id' => 'wrong-client'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    test()->postJson('/workspace-mcp/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $key['refresh_token'], 'client_id' => 'registered-client'])->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);
    test()->postJson('/workspace-mcp/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $key['refresh_token'], 'client_id' => 'registered-client'])->assertStatus(400);
});

it('keeps failed personal mailbox drafts private and rejects another persons mailbox', function () {
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'Mailbox company', 'user_id' => $user->id]);
    $account = Connection::create(['kind' => 'mailbox', 'user_id' => $user->id, 'provider' => 'google', 'address' => 'owner@example.test', 'credentials' => ['access_token' => 'fake-access', 'expires_at' => time() + 3600], 'data' => []]);
    Http::fake(['*' => Http::response(['error' => 'test failure'], 500)]);
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.leads.email', $company->id), ['mailbox_id' => $account->id, 'to' => 'customer@example.test', 'subject' => 'Private failed draft', 'body' => 'Private message'])->assertUnprocessable();
    expect(Email::where('subject', 'Private failed draft')->count())->toBe(1);
    $other = User::create(['name' => 'Second rep', 'email' => uniqid().'@example.test', 'password' => bcrypt('password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $user->role_id]);
    test()->actingAs($other, 'user');
    expect(Email::where('subject', 'Private failed draft')->count())->toBe(0);
    test()->postJson(route('admin.workspace.leads.email', $company->id), ['mailbox_id' => $account->id, 'to' => 'customer@example.test', 'subject' => 'Unauthorized send', 'body' => 'Rejected'])->assertNotFound();
    expect(DB::table('emails')->where('subject', 'Unauthorized send')->count())->toBe(0);
});

it('enrolls a workflow once and attaches its internal tasks to the company', function () {
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'Workflow company', 'user_id' => $user->id]);
    $flow = Record::create(['kind' => 'workflow', 'title' => 'Onboarding', 'status' => 'active', 'data' => ['steps' => [['days' => 2, 'action' => 'task', 'title' => 'Check {{lead}} setup']]]]);
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.workflows.enroll', $flow->id), ['organization_id' => $company->id])->assertOk();
    test()->postJson(route('admin.workspace.workflows.enroll', $flow->id), ['organization_id' => $company->id])->assertOk();
    expect(DB::table('workspace_organization_activities')->where('organization_id', $company->id)->count())->toBe(1);
});

it('completes MCP OAuth with PKCE and rejects authorization code replay', function () {
    $client = test()->postJson('/workspace-mcp/oauth/register', ['client_name' => 'Test AI', 'redirect_uris' => ['https://client.example/callback']])->assertCreated()->json('client_id');
    $verifier = str_repeat('a', 64);
    $params = ['client_id' => $client, 'redirect_uri' => 'https://client.example/callback', 'response_type' => 'code', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'scope' => 'read', 'state' => 'test-state'];
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.mcp.authorize').'?'.http_build_query($params))->assertOk()->assertSee('Test AI');
    $approval = test()->post(route('admin.workspace.mcp.accept'), $params + ['decision' => 'allow', 'grant_write' => in_array('write', explode(' ', $params['scope'] ?? '')) ? 1 : 0])->assertRedirect();
    parse_str(parse_url($approval->headers->get('Location'), PHP_URL_QUERY), $callback);
    expect($callback['state'])->toBe('test-state');
    $exchange = ['grant_type' => 'authorization_code', 'code' => $callback['code'], 'client_id' => $client, 'redirect_uri' => $params['redirect_uri'], 'code_verifier' => $verifier];
    test()->postJson('/workspace-mcp/oauth/token', $exchange)->assertOk()->assertJsonStructure(['access_token']);
    test()->postJson('/workspace-mcp/oauth/token', $exchange)->assertStatus(400);
});

it('submits a Plivo message only once for a repeated request key', function () {
    Http::fake(['*' => Http::response(['message_uuid' => ['test-message']], 202)]);
    app(Connections::class)->saveSettings('plivo', ['auth_id' => 'TESTID', 'auth_token' => 'test-token', 'from_number' => '+14155550000']);
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'SMS company', 'user_id' => $user->id]);
    $payload = ['kind' => 'sms', 'to_number' => '+14155551234', 'body' => 'Test', 'request_key' => (string) Str::uuid()];
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.communications.send', $company->id), $payload)->assertOk();
    test()->postJson(route('admin.workspace.communications.send', $company->id), $payload)->assertOk();
    Http::assertSentCount(1);
    expect(Communication::where('request_key', $payload['request_key'])->count())->toBe(1);
});

it('scopes the Corbel activity heatmap to the signed in users CRM access', function () {
    $admin = getDefaultAdmin();
    $rep = User::create(['name' => 'Dashboard rep', 'email' => uniqid().'@example.test', 'password' => bcrypt('password'), 'status' => 1, 'view_permission' => 'individual', 'role_id' => $admin->role_id]);
    Activity::create(['title' => 'My dashboard task', 'type' => 'lunch', 'user_id' => $rep->id, 'is_done' => 0]);
    Activity::create(['title' => 'Private other activity', 'type' => 'note', 'user_id' => $admin->id, 'is_done' => 1]);
    test()->actingAs($rep, 'user');
    $data = app(DashboardMetrics::class)->data();
    expect($data['activity'])->toHaveCount(84);
    expect(collect($data['activity'])->sum('count'))->toBe(1);
});
