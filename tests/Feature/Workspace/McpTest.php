<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\BlacksyncFit;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\CustomerRepository;

uses(DatabaseTransactions::class);

function mcpUser(string $scope = 'global', bool $admin = true): User
{
    $role = Role::create(['name' => 'mcp-'.uniqid(), 'description' => 'test', 'permission_type' => $admin ? 'all' : 'custom', 'permissions' => $admin ? null : ['workspace', 'workspace.edit']]);

    return User::create(['name' => 'MCP User '.uniqid(), 'email' => uniqid('mcp-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => $scope, 'role_id' => $role->id]);
}

function mcpKey(User $user, bool $write = true): string
{
    test()->actingAs($user, 'user')
        ->postJson(route('admin.workspace.mcp.create'), ['name' => 'Test client', 'write' => $write ? 1 : 0])
        ->assertOk();

    $key = session('mcp_new_key');

    auth()->guard('user')->logout();

    return $key;
}

function mcp(string $key, string $method, array $params = [])
{
    return test()->withHeader('Authorization', 'Bearer '.$key)
        ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
}

function mcpTool(string $key, string $name, array $arguments = []): array
{
    $result = mcp($key, 'tools/call', ['name' => $name, 'arguments' => $arguments])->assertOk()->json('result');

    return ['error' => $result['isError'] ?? false, 'data' => json_decode($result['content'][0]['text'], true) ?? $result['content'][0]['text'], 'structured' => $result['structuredContent'] ?? null];
}

function mcpCompany(User $owner): array
{
    $pipeline = securityTestPipeline();

    $organization = Organization::create(['name' => 'Zephyr Roofing '.uniqid(), 'user_id' => $owner->id]);

    $person = Person::create(['name' => 'Quinn Zephyr', 'emails' => [['value' => uniqid('quinn-').'@example.test', 'label' => 'work']], 'organization_id' => $organization->id, 'user_id' => $owner->id]);

    $lead = Lead::create([
        'title' => 'Zephyr roof deal '.uniqid(),
        'lead_value' => 4200,
        'user_id' => $owner->id,
        'person_id' => $person->id,
        'lead_pipeline_id' => $pipeline->id,
        'lead_pipeline_stage_id' => $pipeline->stages()->whereNotIn('code', ['won', 'lost'])->value('id'),
        'lead_source_id' => DB::table('lead_sources')->value('id'),
        'lead_type_id' => DB::table('lead_types')->value('id'),
    ]);

    return [$organization, $person, $lead];
}

it('advertises itself to ChatGPT and Claude', function () {
    $key = mcpKey(mcpUser());

    mcp($key, 'initialize', ['protocolVersion' => '2025-06-18'])
        ->assertOk()
        ->assertJsonPath('result.protocolVersion', '2025-06-18')
        ->assertJsonPath('result.serverInfo.name', 'blacksync-crm');

    $tools = collect(mcp($key, 'tools/list')->json('result.tools'))->keyBy('name');

    expect($tools->keys())->toContain('search', 'fetch', 'blacksync_opportunities', 'list_my_tasks', 'create_lead', 'log_call', 'move_opportunity')
        ->and($tools['search']['annotations']['readOnlyHint'])->toBeTrue()
        ->and($tools['create_lead']['annotations']['readOnlyHint'])->toBeFalse();

    test()->get('/mcp')->assertStatus(405);

    test()->flushHeaders()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
        ->assertUnauthorized()
        ->assertHeader('WWW-Authenticate');

    test()->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('authorization_endpoint', route('admin.workspace.mcp.authorize'));
});

it('searches and fetches records', function () {
    $user = mcpUser();
    [$organization, $person, $lead] = mcpCompany($user);
    $key = mcpKey($user);

    $results = collect(mcpTool($key, 'search', ['query' => 'Zephyr'])['structured']['results'])->pluck('id');

    expect($results)->toContain('company:'.$organization->id, 'contact:'.$person->id, 'deal:'.$lead->id);

    $company = mcpTool($key, 'fetch', ['id' => 'company:'.$organization->id])['data'];

    expect($company['title'])->toBe($organization->name)
        ->and($company['text'])->toContain($lead->title)
        ->and($company['url'])->toBe(route('admin.workspace.leads.view', $organization->id));

    expect(mcpTool($key, 'fetch', ['id' => 'deal:'.$lead->id])['data']['text'])->toContain('4200');

    expect(mcpTool($key, 'fetch', ['id' => 'nonsense'])['error'])->toBeTrue();
});

it('creates leads, logs calls and tasks, and moves deals with write access', function () {
    $user = mcpUser();
    [$organization, , $lead] = mcpCompany($user);
    $key = mcpKey($user);

    $created = mcpTool($key, 'create_lead', ['company' => 'Brand New Co '.uniqid(), 'contact_name' => 'Sam New', 'email' => 'sam@brandnew.io', 'website' => 'brandnew.io']);

    expect($created['error'])->toBeFalse()
        ->and(Organization::find($created['data']['lead_id'])->persons()->value('name'))->toBe('Sam New')
        ->and(BlacksyncFit::find($created['data']['lead_id'])->website)->toBe('brandnew.io');

    expect(mcpTool($key, 'create_lead', ['company' => $organization->name])['error'])->toBeTrue();

    $call = mcpTool($key, 'log_call', ['lead_id' => $organization->id, 'summary' => 'Talked pricing, wants a demo']);

    expect(Activity::find($call['data']['activity_id']))->type->toBe('call')->is_done->toBe(1);

    $task = mcpTool($key, 'create_task', ['lead_id' => $organization->id, 'title' => 'Send demo link', 'due_at' => now()->addDay()->toIso8601String()]);

    expect(collect(mcpTool($key, 'list_my_tasks')['data'])->pluck('id'))->toContain($task['data']['activity_id']);

    expect(mcpTool($key, 'move_opportunity', ['opportunity_id' => $lead->id, 'stage' => 'won'])['data']['stage'])->not->toBeEmpty()
        ->and($lead->fresh()->stage->code)->toBe('won');

    expect(mcpTool($key, 'move_opportunity', ['opportunity_id' => $lead->id, 'stage' => 'no-such-stage'])['error'])->toBeTrue();
});

it('lists BlackSync opportunities and re-runs the agent', function () {
    config(['workspace.ai.key' => null, 'workspace.blacksync.scan_websites' => false]);
    Http::fake();

    $user = mcpUser();
    [$organization] = mcpCompany($user);
    $key = mcpKey($user);

    $analysis = mcpTool($key, 'analyze_blacksync_fit', ['lead_id' => $organization->id]);

    expect($analysis['error'])->toBeFalse()
        ->and($analysis['data']['score'])->toBeInt();

    $list = mcpTool($key, 'blacksync_opportunities', ['limit' => 50])['data'];

    expect(collect($list['companies'])->pluck('lead_id'))->toContain($organization->id)
        ->and($list['about_blacksync'])->toContain('AI phone agents');

    expect(mcpTool($key, 'pipeline_summary')['data'])->toHaveKeys(['open_deals', 'by_stage']);
});

it('keeps read-only keys read-only and respects data scope', function () {
    $owner = mcpUser();
    [$organization] = mcpCompany($owner);

    $readOnly = mcpKey($owner, false);

    expect(collect(mcp($readOnly, 'tools/list')->json('result.tools'))->pluck('name'))->not->toContain('create_lead', 'add_note');

    expect(mcpTool($readOnly, 'add_note', ['lead_id' => $organization->id, 'body' => 'x'])['error'])->toBeTrue();

    $rep = mcpUser('individual', false);
    $repKey = mcpKey($rep);

    expect(mcpTool($repKey, 'get_lead', ['lead_id' => $organization->id])['error'])->toBeTrue()
        ->and(mcpTool($repKey, 'fetch', ['id' => 'company:'.$organization->id])['error'])->toBeTrue()
        ->and(mcpTool($repKey, 'search', ['query' => 'Zephyr'])['structured']['results'])->toBe([]);
});

it('sends a signed-out user back to the approval page after login', function () {
    test()->withoutMiddleware(ThrottleRequests::class);

    $user = mcpUser();

    $client = test()->postJson('/workspace-mcp/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->json('client_id');

    $query = http_build_query(['client_id' => $client, 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'response_type' => 'code', 'code_challenge' => str_repeat('A', 43), 'code_challenge_method' => 'S256', 'state' => 's']);

    $authorize = Request::create(route('admin.workspace.mcp.authorize').'?'.$query)->fullUrl();

    test()->get('/workspace-mcp/oauth/authorize?'.$query)->assertRedirectContains(route('admin.workspace.mcp.authorize').'?')->assertRedirectContains('state=s');

    test()->get($authorize)
        ->assertRedirect(route('admin.session.create'))
        ->assertSessionHas('workspace.mcp.resume', $authorize);

    // A browser carries the session to the login form; the test client needs it passed along.
    test()->withSession(['workspace.mcp.resume' => $authorize])
        ->post(route('admin.session.store'), ['email' => $user->email, 'password' => 'a-strong-password'])
        ->assertRedirect($authorize);

    auth()->guard('user')->logout();

    test()->withSession(['workspace.mcp.resume' => 'https://evil.example/steal'])
        ->post(route('admin.session.store'), ['email' => $user->email, 'password' => 'a-strong-password'])
        ->assertRedirect()
        ->assertRedirectContains('/admin');

    test()->actingAs($user, 'user');

    test()->get($authorize)->assertOk()->assertSee('Make changes')->assertSee('grant_write', false);

    $approval = test()->post(route('admin.workspace.mcp.accept'), ['client_id' => $client, 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'response_type' => 'code', 'code_challenge' => str_repeat('A', 43), 'code_challenge_method' => 'S256', 'state' => 's', 'decision' => 'allow', 'grant_write' => 1]);

    expect($approval->headers->get('Location'))->toStartWith('https://claude.ai/api/mcp/auth_callback?');
});

it('exposes scoped sources and customers while keeping finance and native accounts private', function () {
    $user = mcpUser('individual', false);
    $other = mcpUser();
    [$own] = mcpCompany($user);
    [$foreign] = mcpCompany($other);
    app(AttributionService::class)->touch($own->id, 'website', 'mcp-own:'.$own->id, 'test');
    app(AttributionService::class)->touch($foreign->id, 'website', 'mcp-other:'.$foreign->id, 'test');
    foreach ([$own, $foreign] as $company) {
        app(CustomerRepository::class)->create(['organization_id' => $company->id, 'customer_type' => 'custom', 'lifecycle' => 'onboarding']);
    }
    $account = app(ConnectionRepository::class)->create(['kind' => 'native', 'provider' => 'blacksync', 'user_id' => $other->id, 'address' => (string) Str::uuid(), 'credentials' => ['access_token' => 'never-return-this-token'], 'data' => ['account_name' => 'Foreign customer account'], 'status' => 'connected']);
    $key = mcpKey($user, false);
    $tools = collect(mcp($key, 'tools/list')->json('result.tools'))->pluck('name');
    expect($tools)->toContain('list_customers', 'list_sources', 'list_native_accounts', 'get_native_snapshot')->not->toContain('get_revenue_metrics');
    $customers = mcpTool($key, 'list_customers');
    expect(collect($customers['data'])->pluck('organization_id')->all())->toBe([$own->id]);
    expect(collect(mcpTool($key, 'list_sources')['data'])->firstWhere('code', 'website')['company_count'])->toBe(1);
    expect(mcpTool($key, 'list_native_accounts')['data'])->toBe([]);
    expect(mcpTool($key, 'get_native_snapshot', ['connection_id' => $account->id, 'resource' => 'calls'])['error'])->toBeTrue();
    expect(mcpTool($key, 'get_revenue_metrics')['error'])->toBeTrue();
    Http::assertNothingSent();
});

it('manages companies, contacts, opportunities and tasks over MCP with audit and undo', function () {
    $user = mcpUser();
    securityTestPipeline();
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.mcp.create'), ['name' => 'Manager', 'access' => 'manage'])->assertOk();
    $key = session('mcp_new_key');
    auth()->guard('user')->logout();

    $names = collect(mcp($key, 'tools/list')->json('result.tools'))->pluck('name');
    expect($names)->toContain('create_company', 'update_opportunity', 'merge_contacts', 'create_pipeline', 'undo_ai_change');

    $company = mcpTool($key, 'create_company', ['name' => 'Fred Brokers '.uniqid(), 'contact' => ['name' => 'Fred Stone', 'email' => uniqid('fred-').'@example.test'], 'opportunity' => ['title' => 'Fred onboarding', 'value' => 900]]);
    expect($company['error'])->toBeFalse()->and($company['structured']['action'])->toBe('created');
    $dealId = $company['structured']['opportunity_id'];

    $again = mcpTool($key, 'create_company', ['name' => $company['structured']['name']]);
    expect($again['structured']['duplicate'])->toBeTrue();

    $won = mcpTool($key, 'move_opportunity', ['opportunity_id' => $dealId, 'stage' => 'won']);
    expect($won['structured']['changes']['status'])->toBe(['from' => 'open', 'to' => 'won']);

    $task = mcpTool($key, 'create_task', ['title' => 'Onboard Fred', 'opportunity_id' => $dealId, 'due_at' => now()->addDay()->toDateString()]);
    expect($task['error'])->toBeFalse()->and(DB::table('lead_activities')->where('lead_id', $dealId)->where('activity_id', $task['structured']['id'])->exists())->toBeTrue();

    $update = mcpTool($key, 'update_company', ['company_id' => $company['structured']['id'], 'lifecycle' => 'customer', 'add_tags' => ['vip']]);
    expect($update['structured']['changes']['lifecycle']['to'])->toBe('customer');

    $preview = mcpTool($key, 'delete_company', ['company_id' => $company['structured']['id']]);
    expect($preview['structured']['status'])->toBe('confirmation_required')
        ->and(DB::table('organizations')->where('id', $company['structured']['id'])->exists())->toBeTrue();
    $deleted = mcpTool($key, 'delete_company', ['company_id' => $company['structured']['id'], 'confirm_token' => $preview['structured']['confirm_token']]);
    expect(DB::table('organizations')->where('id', $company['structured']['id'])->exists())->toBeFalse();

    $undo = mcpTool($key, 'undo_ai_change', ['audit_id' => $deleted['structured']['audit_id']]);
    mcpTool($key, 'undo_ai_change', ['audit_id' => $deleted['structured']['audit_id'], 'confirm_token' => $undo['structured']['confirm_token']]);
    expect(DB::table('organizations')->where('id', $company['structured']['id'])->exists())->toBeTrue()
        ->and(DB::table('workspace_mcp_calls')->where('user_id', $user->id)->where('tool', 'create_company')->where('status', 'ok')->exists())->toBeTrue();
});

it('keeps read-only connections from changing records and replays idempotent calls', function () {
    $user = mcpUser();
    $read = mcpKey($user, false);
    expect(collect(mcp($read, 'tools/list')->json('result.tools'))->pluck('name'))->not->toContain('create_company');
    $denied = mcpTool($read, 'create_company', ['name' => 'Nope '.uniqid()]);
    expect($denied['error'])->toBeTrue();

    $write = mcpKey($user, true);
    $first = mcpTool($write, 'create_company', ['name' => 'Idem '.uniqid(), 'idempotency_key' => 'key-'.uniqid()]);
    $args = ['name' => $first['structured']['name'], 'idempotency_key' => DB::table('workspace_mcp_calls')->where('tool', 'create_company')->latest('id')->value('idempotency_key')];
    $second = mcpTool($write, 'create_company', $args);
    expect($second['structured']['id'])->toBe($first['structured']['id'])->and($second['structured']['replayed'] ?? false)->toBeTrue();
});
