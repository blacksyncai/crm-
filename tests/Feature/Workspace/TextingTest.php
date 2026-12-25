<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Services\A2pRegistration;
use Webkul\Workspace\Services\Connections;
use Webkul\Workspace\Services\TextAutomations;
use Webkul\Workspace\Services\Twilio;

uses(DatabaseTransactions::class);

/** Made-up Twilio ids and a fictional business: no real account or person. */
// Built at runtime so the fake value is not mistaken for a real Account SID by secret scanners.
define('TX_SID', 'AC'.str_repeat('0a', 16));
const TX_TOKEN = 'test-auth-token-0123456789';

function txConnect(array $extra = []): void
{
    Connection::where('kind', 'settings')->where('provider', 'twilio')->delete();
    app(Connections::class)->saveSettings('twilio', ['account_sid' => TX_SID, 'auth_token' => TX_TOKEN, 'from_number' => '+13135550100'] + $extra);
}

function txSign(string $url, array $params): string
{
    ksort($params);
    $data = $url;
    foreach ($params as $k => $v) {
        $data .= $k.$v;
    }

    return base64_encode(hash_hmac('sha1', $data, TX_TOKEN, true));
}

function txForm(array $overrides = []): array
{
    $draft = A2pRegistration::draft(['business_name' => 'Fixture Homes LLC', 'website' => 'https://fixture-homes.test', 'industry' => 'REAL_ESTATE']);

    return array_merge(['business_name' => 'Fixture Homes LLC', 'business_type' => 'Limited Liability Corporation', 'ein' => '12-3456789', 'industry' => 'REAL_ESTATE', 'website' => 'https://fixture-homes.test',
        'company_type' => 'private', 'street' => '1 Test Way', 'city' => 'Testville', 'region' => 'MI', 'postal_code' => '48000', 'rep_first' => 'Pat', 'rep_last' => 'Example',
        'rep_email' => 'pat@fixture-homes.test', 'rep_phone' => '+13135550199', 'rep_title' => 'Owner', 'rep_position' => 'CEO', 'brand_type' => 'low_volume', 'usecase' => 'LOW_VOLUME',
        'privacy_url' => 'https://fixture-homes.test/privacy', 'terms_url' => 'https://fixture-homes.test/terms', 'has_links' => '', 'has_phone' => ''] + $draft, $overrides);
}

it('checks Twilio keys before saving them, and refuses wrong ones', function () {
    Connection::where('kind', 'settings')->where('provider', 'twilio')->delete();
    Http::fake([
        'api.twilio.com/2010-04-01/Accounts/'.TX_SID.'.json' => Http::sequence()->push(['status' => 'active', 'friendly_name' => 'Fixture Homes', 'type' => 'Full'])->push(['message' => 'Authenticate'], 401),
    ]);

    test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.texting.connect'), ['account_sid' => TX_SID, 'auth_token' => TX_TOKEN])->assertRedirect(route('admin.workspace.texting.index'));
    expect(app(Twilio::class)->settings())->toMatchArray(['account_sid' => TX_SID, 'friendly_name' => 'Fixture Homes'])
        ->and(DB::table('workspace_connections')->where('provider', 'twilio')->value('credentials'))->not->toContain(TX_TOKEN);

    test()->post(route('admin.workspace.texting.connect'), ['account_sid' => TX_SID, 'auth_token' => 'wrong-token-0123456789'])->assertSessionHasErrors('auth_token');
    test()->post(route('admin.workspace.texting.connect'), ['account_sid' => 'nope', 'auth_token' => TX_TOKEN])->assertSessionHasErrors('account_sid');
});

it('picks a texting number and points its replies at this workspace', function () {
    txConnect(['from_number' => null]);
    Http::fake([
        '*/IncomingPhoneNumbers.json*' => Http::response(['incoming_phone_numbers' => [['sid' => 'PN0123456789abcdef0123456789abcdef', 'phone_number' => '+13135550111', 'friendly_name' => 'Main', 'capabilities' => ['sms' => true, 'voice' => true]]]]),
        '*/IncomingPhoneNumbers/PN0123456789abcdef0123456789abcdef.json' => Http::response(['sid' => 'PN0123456789abcdef0123456789abcdef']),
    ]);

    test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.texting.number'), ['number' => '+13135550111'])->assertSessionHasNoErrors();

    expect(app(Twilio::class)->settings()['from_number'])->toBe('+13135550111');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), 'PN0123456789abcdef0123456789abcdef.json') && str_contains((string) $r['SmsUrl'], '/workspace-twilio/inbound'));
    test()->post(route('admin.workspace.texting.number'), ['number' => '+19995550000'])->assertSessionHasErrors('number');
});

it('texts a lead through the workspace Twilio account once connected', function () {
    txConnect();
    Http::fake(['*/Messages.json' => Http::response(['sid' => 'SM0123456789abcdef0123456789abcdef', 'status' => 'queued'], 201)]);
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'Texting company', 'user_id' => $user->id]);

    test()->actingAs($user, 'user')->postJson(route('admin.workspace.communications.send', $company->id), ['kind' => 'sms', 'to_number' => '+13135550123', 'body' => 'Hello from the test', 'request_key' => (string) Str::uuid()])
        ->assertOk()->assertJson(['message' => 'Text sent through Twilio.']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/Accounts/'.TX_SID.'/Messages.json') && $r['From'] === '+13135550100' && $r['To'] === '+13135550123' && str_contains($r['StatusCallback'], '/workspace-twilio/status/'));
    expect(DB::table('workspace_communications')->where('organization_id', $company->id)->value('remote_id'))->toBe('SM0123456789abcdef0123456789abcdef');
});

it('accepts only Twilio-signed texts, files them on the lead, and honours STOP and START', function () {
    txConnect();
    $url = app(Twilio::class)->inboundUrl();
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'Replying company', 'user_id' => $user->id]);
    Person::create(['name' => 'Replying Person', 'organization_id' => $company->id, 'user_id' => $user->id, 'emails' => [], 'contact_numbers' => [['value' => '+13135550177', 'label' => 'work']]]);
    $params = ['From' => '+13135550177', 'To' => '+13135550100', 'Body' => 'STOP', 'MessageSid' => 'SM'.str_repeat('a', 32)];

    test()->post($url, $params, ['X-Twilio-Signature' => 'forged'])->assertForbidden();
    test()->post($url, $params, ['X-Twilio-Signature' => txSign($url, $params)])->assertOk();
    test()->post($url, $params, ['X-Twilio-Signature' => txSign($url, $params)])->assertOk();

    expect(DB::table('workspace_communications')->where('remote_id', $params['MessageSid'])->count())->toBe(1)
        ->and(DB::table('workspace_communications')->where('remote_id', $params['MessageSid'])->value('organization_id'))->toBe($company->id)
        ->and(DB::table('workspace_suppressions')->where('value', '+13135550177')->value('reason'))->toBe('Replied STOP by text');

    $start = ['Body' => 'start', 'MessageSid' => 'SM'.str_repeat('b', 32)] + $params;
    test()->post($url, $start, ['X-Twilio-Signature' => txSign($url, $start)])->assertOk();
    expect(DB::table('workspace_suppressions')->where('value', '+13135550177')->exists())->toBeFalse();
});

it('records delivery results with a plain explanation', function () {
    txConnect();
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'Receipt company', 'user_id' => $user->id]);
    $id = DB::table('workspace_communications')->insertGetId(['organization_id' => $company->id, 'user_id' => $user->id, 'kind' => 'sms', 'direction' => 'outgoing', 'status' => 'queued', 'from_number' => '+13135550100', 'to_number' => '+13135550123', 'body' => 'x', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $url = app(Twilio::class)->statusUrl($id);
    $params = ['MessageStatus' => 'undelivered', 'ErrorCode' => '30034'];

    test()->post($url, $params, ['X-Twilio-Signature' => txSign($url, $params)])->assertNoContent();

    $row = DB::table('workspace_communications')->find($id);
    expect($row->status)->toBe('undelivered')->and(json_decode($row->data, true)['error'])->toContain('not yet registered');
});

it('catches the usual A2P rejection reasons before anything is sent', function () {
    $a2p = app(A2pRegistration::class);
    $fields = fn (array $form) => collect($a2p->preflight($form, false))->where('level', 'fix')->pluck('field')->all();

    expect($fields(txForm()))->toBe([])
        ->and($fields(txForm(['sample_1' => 'Fixture Homes LLC: hi there friend', 'sample_2' => 'Fixture Homes LLC: call me back soon please', 'sample_3' => ''])))->toContain('sample_1')
        ->and($fields(txForm(['sample_3' => 'Fixture Homes LLC: see bit.ly/abc. Reply STOP to opt out.', 'has_links' => '1'])))->toContain('sample_1')
        ->and($fields(txForm(['sample_3' => 'Fixture Homes LLC: see https://fixture-homes.test/x. Reply STOP to opt out.'])))->toContain('has_links')
        ->and($fields(txForm(['ein' => '123', 'privacy_url' => '', 'website' => 'fixture-homes.test'])))->toContain('ein', 'privacy_url', 'website')
        ->and($fields(txForm(['message_flow' => 'People fill in our website form and we text them about their home.'])))->toContain('message_flow');
});

it('files the registration in Twilio order, resumes after a failure, and files the campaign once the brand is approved', function () {
    txConnect();
    $calls = [];
    $brandStatus = 'IN_REVIEW';
    $failTrust = true;
    Http::fake(function ($request) use (&$calls, &$brandStatus, &$failTrust) {
        $url = $request->url();
        $calls[] = $request->method().' '.preg_replace('~^https://[^/]+~', '', $url);
        $json = fn ($data, $status = 201) => Http::response($data, $status);

        return match (true) {
            str_ends_with($url, '/v1/CustomerProfiles') && $request->method() === 'POST' => $json(['sid' => 'BU'.str_repeat('1', 32), 'status' => 'draft']),
            str_ends_with($url, '/v1/EndUsers') => $json(['sid' => 'IT'.Str::random(32)]),
            str_contains($url, '/EntityAssignments') => $json(['sid' => 'BV'.Str::random(32)]),
            str_ends_with($url, '/Addresses.json') => $json(['sid' => 'AD'.str_repeat('2', 32)]),
            str_ends_with($url, '/v1/SupportingDocuments') => $json(['sid' => 'RD'.str_repeat('3', 32)]),
            str_contains($url, '/Evaluations') => $json(['status' => 'compliant']),
            str_ends_with($url, '/v1/TrustProducts') && $request->method() === 'POST' => $failTrust ? $json(['message' => 'Service unavailable'], 503) : $json(['sid' => 'BU'.str_repeat('4', 32), 'status' => 'draft']),
            str_contains($url, '/v1/CustomerProfiles/') && $request->method() === 'GET' => $json(['status' => 'twilio-approved'], 200),
            str_contains($url, '/v1/TrustProducts/') && $request->method() === 'GET' => $json(['status' => 'twilio-approved'], 200),
            str_contains($url, '/v1/CustomerProfiles/') || str_contains($url, '/v1/TrustProducts/') => $json(['status' => 'pending-review'], 200),
            str_ends_with($url, '/a2p/BrandRegistrations') => $json(['sid' => 'BN'.str_repeat('5', 32), 'status' => 'PENDING']),
            str_contains($url, '/a2p/BrandRegistrations/') => $json(['status' => $brandStatus], 200),
            str_ends_with($url, '/v1/Services') => $json(['sid' => 'MG'.str_repeat('6', 32)]),
            str_contains($url, '/IncomingPhoneNumbers.json') => $json(['incoming_phone_numbers' => [['sid' => 'PN'.str_repeat('7', 32), 'phone_number' => '+13135550100', 'capabilities' => ['sms' => true]]]], 200),
            str_ends_with($url, '/PhoneNumbers') => $json(['sid' => 'PN'.str_repeat('7', 32)]),
            str_ends_with($url, '/Compliance/Usa2p') => $json(['sid' => 'QE'.str_repeat('8', 32), 'campaign_status' => 'IN_PROGRESS']),
            str_contains($url, '/Compliance/Usa2p/') => $json(['campaign_status' => 'VERIFIED'], 200),
            default => $json(['message' => 'unexpected '.$url], 500),
        };
    });
    $a2p = app(A2pRegistration::class);
    $a2p->saveForm(txForm(), null);

    $first = $a2p->submit(null);
    expect($first['status'])->toBe('needs_attention')->and($first['error'])->toContain('Messaging profile')
        ->and($first['sids'])->toHaveKeys(['profile', 'business', 'rep', 'address', 'profile_submitted'])->not->toHaveKey('brand');
    $profileCreates = collect($calls)->filter(fn ($c) => $c === 'POST /v1/CustomerProfiles')->count();

    $failTrust = false;
    $second = $a2p->submit(null);
    expect($second['status'])->toBe('in_review')->and($second['sids'])->toHaveKeys(['trust', 'brand', 'service', 'service_number'])->not->toHaveKey('campaign')
        ->and(collect($calls)->filter(fn ($c) => $c === 'POST /v1/CustomerProfiles')->count())->toBe($profileCreates);

    // Still in review: no campaign yet.
    expect($a2p->refresh()['sids'])->not->toHaveKey('campaign');

    $brandStatus = 'APPROVED';
    $a2p->refresh();
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/Compliance/Usa2p') && substr_count($r->body(), 'MessageSamples=') === 3 && str_contains($r->body(), 'PrivacyPolicyUrl='));
    $done = $a2p->refresh();
    expect($done['status'])->toBe('approved')->and(app(Twilio::class)->settings()['messaging_service_sid'])->toBe('MG'.str_repeat('6', 32));
});

it('needs the fee confirmation before submitting', function () {
    txConnect();
    app(A2pRegistration::class)->saveForm(txForm(), null);
    Http::fake();

    test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.texting.submit'))->assertSessionHasErrors('fees');
    Http::assertNothingSent();
});

it('shows the texting settings page', function () {
    Connection::where('kind', 'settings')->where('provider', 'twilio')->delete();

    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.texting.index'))->assertOk()->assertSee('Connect your Twilio account')->assertSee('Register for A2P 10DLC');
});

it('texts a missed caller once, only when switched on, never to a do-not-contact number', function () {
    txConnect();
    Http::fake(['*/Messages.json' => Http::response(['sid' => 'SM'.str_repeat('c', 32), 'status' => 'queued'], 201)]);
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'Missed company', 'user_id' => $user->id]);
    $call = fn (string $from) => (object) ['id' => DB::table('workspace_communications')->insertGetId(['organization_id' => $company->id, 'user_id' => $user->id, 'kind' => 'call', 'direction' => 'incoming',
        'status' => 'missed', 'from_number' => $from, 'to_number' => '+13135550100', 'body' => '', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]),
        'organization_id' => $company->id, 'user_id' => $user->id, 'direction' => 'incoming', 'from_number' => $from];
    $auto = app(TextAutomations::class);

    expect($auto->missedCall($call('+13135550144')))->toBeFalse();
    Http::assertNothingSent();

    test()->actingAs($user, 'user')->post(route('admin.workspace.texting.automations'), ['missed_on' => '1', 'missed_text' => 'Sorry we missed you!'])->assertSessionHasErrors('missed_text');
    test()->post(route('admin.workspace.texting.automations'), ['missed_on' => '1', 'missed_text' => 'Hi, {business} here. Sorry we missed your call. Reply STOP to opt out.'])->assertSessionHasNoErrors();

    expect($auto->missedCall($call('+13135550144')))->toBeTrue()
        ->and($auto->missedCall($call('+13135550144')))->toBeFalse();
    DB::table('workspace_suppressions')->insert(['account_key' => 'crm', 'kind' => 'phone', 'value' => '+13135550155', 'reason' => 'Asked not to be contacted', 'created_at' => now()]);
    expect($auto->missedCall($call('+13135550155')))->toBeFalse();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['To'] === '+13135550144' && str_contains($r['Body'], 'Sorry we missed your call') && ! str_contains($r['Body'], '{business}'));
});

it('saves texts and fills them for each lead without guessing missing fields', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.texting.templates.store'), ['title' => 'First touch', 'body' => 'Hi {first_name}, this is {my_name} at {business}.'])->assertSessionHasNoErrors();
    $auto = app(TextAutomations::class);

    expect(collect($auto->templates())->pluck('title'))->toContain('First touch')
        ->and($auto->fill('Hi {first_name}, this is {my_name}.', ['first_name' => 'Pat', 'my_name' => 'Sam']))->toBe('Hi Pat, this is Sam.')
        ->and($auto->fill('Hi {first_name}, this is {my_name}.', ['my_name' => 'Sam']))->toBe('Hi, this is Sam.');
});
