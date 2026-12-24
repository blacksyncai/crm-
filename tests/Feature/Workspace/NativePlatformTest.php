<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;
use Webkul\Workspace\Jobs\SyncNativeAccount;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Platform\CampaignEnrollment;
use Webkul\Workspace\Platform\EventInbox;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Platform\Suppression;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\ExternalEventRepository;

uses(DatabaseTransactions::class);
function nativeFixture(): Connection
{
    return app(ConnectionRepository::class)->create(['kind' => 'native', 'provider' => 'blacksync', 'address' => (string) Str::uuid(), 'user_id' => getDefaultAdmin()->id, 'status' => 'unverified', 'credentials' => ['access_token' => 'native-test-token', 'expires_at' => time() + 3600, 'webhook_secret' => str_repeat('n', 40)], 'data' => ['account_id' => 'ad71a442-957f-4dfc-83ce-d34a07570869', 'account_name' => 'Internal test account', 'account_type' => 'internal', 'allow_write' => false, 'enabled' => true]]);
}
beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
});
it('keeps native account data private and prohibits campaign changes on read only connections', function () {
    $connection = nativeFixture();
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.native.index'))->assertOk()->assertSee('Internal test account')->assertDontSee('native-test-token');
    test()->get(route('admin.workspace.native.show', $connection->id))->assertOk()->assertSee('No synchronized agents');
    test()->postJson(route('admin.workspace.native.action', $connection->id), ['campaign_id' => (string) Str::uuid(), 'action' => 'start_campaign', 'confirmed' => 1])->assertForbidden();
    Http::assertNothingSent();
    $other = User::create(['name' => 'Other native user', 'email' => uniqid().'@example.test', 'password' => bcrypt('password'), 'role_id' => getDefaultAdmin()->role_id, 'status' => 1, 'view_permission' => 'global']);
    test()->actingAs($other, 'user')->get(route('admin.workspace.native.show', $connection->id))->assertNotFound();
});
it('verifies native business event signatures and deduplicates by call identity', function () {
    $connection = nativeFixture();
    $callId = (string) Str::uuid();
    $payload = ['id' => 'evt_delivery1', 'event' => 'call.completed', 'created_at' => now()->toIso8601String(), 'data' => ['call_id' => $callId, 'outcome' => 'interested', 'contact' => ['name' => uniqid('AI prospect '), 'email' => uniqid().'@example.test', 'phone' => '+14155550177', 'company' => uniqid('AI Company ')]]];
    $send = function ($p) use ($connection) {
        $raw = json_encode($p);

        return test()->call('POST', route('workspace.native.ingest', $connection->address), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_BLACKSYNC_SIGNATURE' => 'sha256='.hash_hmac('sha256', $raw, str_repeat('n', 40))], $raw);
    };
    $send($payload)->assertStatus(202);
    $payload['id'] = 'evt_delivery2';
    $send($payload)->assertStatus(202);
    $event = app(ExternalEventRepository::class)->getModel()->newQuery()->where('connection_id', $connection->id)->first();
    expect(DB::table('workspace_external_events')->where('connection_id', $connection->id)->count())->toBe(1);
    Http::fake(['https://blacksync.si/api/mcp' => Http::response(['jsonrpc' => '2.0', 'result' => ['content' => [['type' => 'text', 'text' => json_encode(['id' => $callId, 'call_type' => 'outbound', 'summary' => 'Requested a human follow-up.', 'started_at' => now()->toIso8601String()])]]]])]);
    app(EventInbox::class)->process($event->id);
    $event->refresh();
    expect($event->status)->toBe('processed');
    expect(DB::table('workspace_task_triggers')->where('source_type', 'external_event')->where('source_id', (string) $event->id)->count())->toBe(1);
    $source = DB::table('workspace_lead_profiles')->where('organization_id', $event->organization_id)->value('original_source_id');
    expect(DB::table('workspace_acquisition_sources')->where('id', $source)->value('code'))->toBe('ai_outbound');
    expect($connection->fresh()->status)->toBe('unverified'); // A webhook never impersonates a complete native sync.
});
it('stores customer campaign events without creating internal sales leads', function () {
    $connection = nativeFixture();
    $connection->data = array_merge($connection->data, ['account_type' => 'managed']);
    $connection->save();
    $before = DB::table('organizations')->count();
    $event = app(EventInbox::class)->receive($connection, 'call.completed:customer', 'call.completed', ['event' => 'call.completed', 'data' => ['call_id' => (string) Str::uuid(), 'outcome' => 'interested']]);
    app(EventInbox::class)->process($event->id);
    expect(DB::table('organizations')->count())->toBe($before);
    Http::assertNothingSent();
});
it('starts native OAuth with a server stored PKCE verifier and rejects a replayed callback state', function () {
    Http::fake(['https://blacksync.si/api/oauth/register' => Http::response(['client_id' => 'crm-client'], 201)]);
    test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.native.connect'), ['account_type' => 'internal'])->assertRedirect();
    $pending = session('native.oauth');
    expect($pending['verifier'])->toHaveLength(64);
    expect($pending['client_id'])->toBe('crm-client');
    test()->get(route('admin.workspace.native.callback', ['state' => 'wrong', 'code' => 'bogus']))->assertForbidden();
    Http::assertSentCount(1);
});

it('previews campaign enrollment without writes and suppresses previously submitted contacts', function () {
    $connection = nativeFixture();
    $connection->update(['data' => array_merge($connection->data, ['allow_write' => true])]);
    $person = Person::create(['name' => 'Enrollment Test', 'user_id' => getDefaultAdmin()->id, 'contact_numbers' => [['label' => 'work', 'value' => '+14155550188']], 'emails' => [['label' => 'work', 'value' => uniqid().'@example.test']]]);
    $campaign = (string) Str::uuid();
    Http::fake(function ($request) use ($campaign) {
        $tool = $request['params']['name'];
        $response = match ($tool) {
            'get_campaign' => ['id' => $campaign, 'direction' => 'outbound', 'status' => 'paused', 'name' => 'Safe preview'],
            'list_contacts' => ['total' => 0, 'contacts' => []],
            'add_contacts' => ['added' => 1, 'failed' => []],
            default => throw new RuntimeException('Unexpected tool '.$tool),
        };

        return Http::response(['jsonrpc' => '2.0', 'result' => ['structuredContent' => $response]]);
    });
    $service = app(CampaignEnrollment::class);
    expect($service->preview($connection, $person, $campaign)['eligible'])->toBeTrue();
    Http::assertNotSent(fn ($r) => in_array($r['params']['name'], ['add_contacts', 'bulk_update_contacts', 'start_campaign']));
    expect($service->enroll($connection, $person, $campaign, getDefaultAdmin()->id)['reason'])->toContain('Enrollment confirmed');
    expect($service->enroll($connection, $person, $campaign, getDefaultAdmin()->id)['eligible'])->toBeFalse();
    Http::assertSentCount(5); // preview lookup, campaign check + lookup + add, then campaign recheck.
    Http::assertNotSent(fn ($r) => $r['params']['name'] === 'start_campaign');
    DB::table('workspace_suppressions')->insert(['account_key' => 'crm', 'kind' => 'phone', 'value' => '+14155550188', 'reason' => 'Test suppression', 'created_at' => now()]);
    expect(fn () => app(Suppression::class)->ensureAllowed('phone', '+1 (415) 555-0188'))->toThrow(ValidationException::class);
});

it('honors canonical DNC even when a signed completion payload has an older interested outcome', function () {
    $connection = nativeFixture();
    $call = (string) Str::uuid();
    $phone = '+14155550191';
    $before = DB::table('organizations')->count();
    $event = app(EventInbox::class)->receive($connection, 'call.completed:'.$call, 'call.completed', ['data' => ['call_id' => $call, 'outcome' => 'interested', 'contact' => ['name' => uniqid('Delayed prospect '), 'phone' => $phone]]]);
    Http::fake(['https://blacksync.si/api/mcp' => Http::response(['jsonrpc' => '2.0', 'result' => ['structuredContent' => ['id' => $call, 'outcome' => 'do_not_call', 'call_type' => 'outbound']]])]);
    app(EventInbox::class)->process($event->id);
    expect(DB::table('organizations')->count())->toBe($before);
    expect(DB::table('workspace_suppressions')->where('account_key', $connection->data['account_id'])->where('value', $phone)->exists())->toBeTrue();
    expect($event->fresh()->status)->toBe('processed');
});

it('keeps a disconnected account disconnected when a sync was already running, and drops it from the list', function () {
    $connection = nativeFixture();
    $connection->update(['status' => 'disconnected', 'credentials' => [], 'data' => array_merge($connection->data, ['enabled' => false])]);
    Http::fake(['*/api/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    expect(fn () => app(NativeClient::class)->sync($connection->fresh()))->toThrow(Exception::class);
    (new SyncNativeAccount($connection->id))->handle(app(NativeClient::class));

    expect($connection->fresh()->status)->toBe('disconnected');
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.native.index'))->assertOk()->assertDontSee('Internal test account');
});
