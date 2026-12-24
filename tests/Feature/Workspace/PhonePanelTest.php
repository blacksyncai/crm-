<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Services\Plivo;

beforeEach(function () {
    config(['workspace.mailboxes.plivo' => ['auth_id' => 'MATESTACCOUNT', 'auth_token' => 'test-token']]);
    Connection::query()->where('kind', 'settings')->whereIn('provider', ['plivo', 'phone', 'phone_endpoint'])->delete();
    Cache::forget('workspace-plivo-numbers');
});

afterEach(function () {
    Person::query()->whereIn('name', ['+15125550199', '+15125550198'])->delete();
    DB::table('notifications')->where('entity_type', 'workspace')->where('title', 'like', '%Inbound +1512555019%')->delete();
    Connection::query()->where('kind', 'settings')->whereIn('provider', ['plivo', 'phone', 'phone_endpoint'])->delete();
    Cache::forget('workspace-plivo-numbers');
});

function fakePlivoPhone(): void
{
    Http::fake(function ($request) {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            str_ends_with($path, '/Number/') => Http::response(['meta' => ['next' => null], 'objects' => [['number' => '14157075948', 'region' => 'California, UNITED STATES', 'voice_enabled' => true, 'sms_enabled' => true, 'alias' => 'Personal Number']]]),
            str_ends_with($path, '/Application/') && $request->method() === 'GET' => Http::response(['objects' => []]),
            str_ends_with($path, '/Application/') => Http::response(['app_id' => '777', 'message' => 'created'], 201),
            str_ends_with($path, '/Endpoint/') => Http::response(['username' => 'bscrm1260101', 'endpoint_id' => '999', 'alias' => 'x'], 201),
            default => Http::response([], 404),
        };
    });
}

it('shows the phone panel in the top bar', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.inbox.index'))->assertOk()->assertSee('data-ws-phone', false)->assertSee('Dial a number');
});

it('returns numbers and saves caller id, recording and call mode per rep', function () {
    fakePlivoPhone();
    $admin = getDefaultAdmin();

    test()->actingAs($admin, 'user')->getJson(route('admin.workspace.phone.state'))
        ->assertOk()->assertJsonPath('configured', true)->assertJsonPath('numbers.0.number', '+14157075948')->assertJsonPath('numbers.0.alias', 'Personal Number');

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone.preferences'), ['caller_id' => '+14157075948', 'record' => true, 'mode' => 'browser'])
        ->assertOk()->assertJsonPath('preferences.caller_id', '+14157075948')->assertJsonPath('preferences.record', true);

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone.preferences'), ['caller_id' => '+19995550000'])->assertUnprocessable();
});

it('creates one browser phone per rep and answers its calls from the chosen caller id', function () {
    fakePlivoPhone();
    $admin = getDefaultAdmin();
    app(Plivo::class)->savePreferences($admin->id, ['caller_id' => '+14157075948', 'record' => true]);

    $first = test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone.token'))->assertOk()->json();
    $again = test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone.token'))->assertOk()->json();
    expect($first['username'])->toBe('bscrm1260101')->and($again)->toBe($first);
    Http::assertSentCount(3); // list apps, create app, create endpoint; the second request reuses it

    $organization = Organization::create(['name' => 'Browser call lead '.uniqid(), 'user_id' => $admin->id]);
    $response = test()->post(URL::signedRoute('workspace.telephony.browser'), [
        'From' => 'sip:bscrm1260101@phone.plivo.com', 'To' => 'sip:14155550123@phone.plivo.com',
        'CallUUID' => 'abc-123-def-456', 'X-PH-Dest' => '14155550123', 'X-PH-Lead' => (string) $organization->id,
    ])->assertOk();

    expect($response->getContent())
        ->toContain('callerId="+14157075948"')
        ->toContain('<Number>+14155550123</Number>')
        ->toContain('<Record');
    $call = Communication::query()->where('request_key', 'browser:abc-123-def-456')->firstOrFail();
    expect($call->organization_id)->toBe($organization->id)->and($call->user_id)->toBe($admin->id)->and($call->to_number)->toBe('+14155550123');

    test()->post(URL::temporarySignedRoute('workspace.telephony.callback', now()->addDay(), ['id' => $call->id, 'event' => 'dialed']), ['DialStatus' => 'completed', 'DialBLegDuration' => '42'])->assertOk();
    expect($call->fresh()->status)->toBe('completed')->and($call->fresh()->data['duration_seconds'])->toBe(42);

    $call->delete();
    $organization->delete();
});

it('rejects browser calls from unknown endpoints or unsigned urls', function () {
    test()->post(URL::signedRoute('workspace.telephony.browser'), ['From' => 'sip:stranger@phone.plivo.com', 'CallUUID' => 'abc-123-def-456', 'X-PH-Dest' => '14155550123'])->assertForbidden();
    test()->post(route('workspace.telephony.browser'), ['From' => 'sip:bscrm1@phone.plivo.com'])->assertForbidden();
});

it('only sends Plivo names it accepts when setting up the browser phone', function () {
    fakePlivoPhone();
    $admin = getDefaultAdmin();
    app(Plivo::class)->savePreferences($admin->id, ['caller_id' => '+14157075948']);

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone.token'))->assertOk();

    Http::assertSent(fn ($request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Application/') && $request->method() === 'POST' && preg_match('/^[A-Za-z0-9_-]+$/', $request['app_name']));
    Http::assertSent(fn ($request) => str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Endpoint/') && preg_match('/^[A-Za-z0-9.+@_-]+$/', $request['alias']));
});

it('explains why Plivo refused to set up the browser phone', function () {
    Http::fake(fn ($request) => match (true) {
        str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Application/') && $request->method() === 'GET' => Http::response(['objects' => [['app_id' => '777', 'app_name' => 'blacksync_crm_browser', 'answer_url' => 'x']]]),
        str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Endpoint/') => Http::response(['error' => ['alias' => ['Invalid Endpoint Alias name.']]], 400),
        default => Http::response(['message' => 'ok']),
    });
    $admin = getDefaultAdmin();
    app(Plivo::class)->savePreferences($admin->id, ['caller_id' => '+14157075948']);

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone.token'))
        ->assertStatus(422)->assertJsonPath('message', 'Plivo could not create your browser phone: Invalid Endpoint Alias name.');
});

it('makes the number picked in settings your caller id and marks voice agent numbers', function () {
    Http::fake(fn ($request) => match (true) {
        str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Number/') => Http::response(['meta' => ['next' => null], 'objects' => [
            ['number' => '14157075948', 'region' => 'California', 'voice_enabled' => true, 'sms_enabled' => true, 'alias' => null, 'application' => '/v1/Account/MATESTACCOUNT/Application/111/'],
            ['number' => '18015550123', 'region' => 'Utah', 'voice_enabled' => true, 'sms_enabled' => true, 'alias' => null, 'application' => null],
        ]]),
        str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Application/') => Http::response(['objects' => [['app_id' => '111', 'app_name' => 'blacksync_pulse']]]),
        default => Http::response([], 404),
    });
    $admin = getDefaultAdmin();

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone_numbers.select'), ['number' => '+18015550123'])->assertOk();
    expect(app(Plivo::class)->preferences($admin->id)['caller_id'])->toBe('+18015550123');

    test()->actingAs($admin, 'user')->get(route('admin.workspace.phone_numbers.index'))
        ->assertOk()->assertSee('Voice agents')->assertSee('Your caller ID');
});

it('keeps voice agent numbers out of the panel unless one is your caller id', function () {
    Http::fake(fn ($request) => match (true) {
        str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Number/') => Http::response(['meta' => ['next' => null], 'objects' => [
            ['number' => '14157075948', 'region' => 'California', 'voice_enabled' => true, 'sms_enabled' => true, 'alias' => null, 'application' => '/v1/Account/MATESTACCOUNT/Application/111/'],
            ['number' => '17372045532', 'region' => 'Texas', 'voice_enabled' => true, 'sms_enabled' => true, 'alias' => null, 'application' => '/v1/Account/MATESTACCOUNT/Application/111/'],
            ['number' => '18015550123', 'region' => 'Utah', 'voice_enabled' => true, 'sms_enabled' => true, 'alias' => null, 'application' => '/v1/Account/MATESTACCOUNT/Application/222/'],
        ]]),
        str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Application/') => Http::response(['objects' => [['app_id' => '111', 'app_name' => 'BlackSync Plivo inbound'], ['app_id' => '222', 'app_name' => 'blacksync_crm']]]),
        default => Http::response([], 404),
    });
    $admin = getDefaultAdmin();
    app(Plivo::class)->savePreferences($admin->id, ['caller_id' => '+17372045532']);

    $numbers = collect(test()->actingAs($admin, 'user')->getJson(route('admin.workspace.phone.state'))->assertOk()->json('numbers'))->pluck('number');

    expect($numbers->all())->toEqualCanonicalizing(['+18015550123', '+17372045532']);
});

it('searches numbers to claim by state', function () {
    Http::fake(fn ($request) => match (true) {
        str_contains($request->url(), '/PhoneNumber/') => Http::response(['objects' => [['number' => '13463445129', 'city' => 'Crosby', 'region' => 'Texas', 'monthly_rental_rate' => '0.50000', 'setup_rate' => '0', 'voice_enabled' => true, 'sms_enabled' => true, 'restriction' => '']]]),
        str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Number/') => Http::response(['meta' => ['next' => null], 'objects' => []]),
        default => Http::response(['objects' => []]),
    });

    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.phone_numbers.index', ['state' => 'Texas']))
        ->assertOk()->assertSee('+13463445129')->assertSee('Claim');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/PhoneNumber/') && $request['region'] === 'Texas' && ! isset($request['pattern']));
});

function inboundCall(string $to, string $from = '+15125550199', array $extra = [])
{
    return test()->post(URL::signedRoute('workspace.telephony.inbound'), ['To' => ltrim($to, '+'), 'From' => ltrim($from, '+'), 'CallUUID' => 'inbound-'.uniqid()] + $extra);
}

it('rings the browser phone of the rep who owns the number and logs the call on the lead', function () {
    Http::fake(fn () => Http::response(['objects' => []]));
    $admin = getDefaultAdmin();
    $plivo = app(Plivo::class);
    $plivo->savePreferences($admin->id, ['caller_id' => '+13463445129', 'record' => true]);
    Connection::create(['kind' => 'settings', 'provider' => 'phone_endpoint', 'user_id' => $admin->id, 'address' => 'bscrm1abc', 'credentials' => ['username' => 'bscrm1abc', 'password' => 'x']]);

    $response = inboundCall('+13463445129')->assertOk();

    expect($response->getContent())->toContain('<User>sip:bscrm1abc@phone.plivo.com</User>')->toContain('timeout="25"')->toContain('missed')->toContain('<Record');
    $call = Communication::query()->where('to_number', '+13463445129')->latest('id')->first();
    expect($call->direction)->toBe('incoming')->and($call->user_id)->toBe($admin->id)->and($call->from_number)->toBe('+15125550199');

    $missed = test()->post(URL::temporarySignedRoute('workspace.telephony.callback', now()->addHour(), ['id' => $call->id, 'event' => 'missed']), ['DialStatus' => 'no-answer'])->assertOk();
    expect($missed->getContent())->toContain('leave a message')->and($call->fresh()->status)->toBe('missed');

    Organization::query()->whereKey($call->organization_id)->where('name', 'like', 'Inbound %')->delete();
    $call->delete();
});

it('refuses inbound calls to numbers that are not the CRM\'s', function () {
    Http::fake(fn ($request) => match (true) {
        str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/Number/') => Http::response(['meta' => ['next' => null], 'objects' => [['number' => '17372045532', 'region' => 'Texas', 'voice_enabled' => true, 'sms_enabled' => true, 'alias' => null, 'application' => '/v1/Account/MATESTACCOUNT/Application/111/']]]),
        default => Http::response(['objects' => [['app_id' => '111', 'app_name' => 'BlackSync Plivo inbound']]]),
    });

    inboundCall('+17372045532')->assertForbidden();
});

it('takes a voicemail when nobody can take an inbound call', function () {
    Http::fake(fn () => Http::response(['objects' => []]));
    $admin = getDefaultAdmin();
    app(Plivo::class)->savePreferences($admin->id, ['caller_id' => '+13463445130']);

    $response = inboundCall('+13463445130', '+15125550198')->assertOk();

    expect($response->getContent())->toContain('leave a message')->not->toContain('<Dial');
    $call = Communication::query()->where('to_number', '+13463445130')->latest('id')->first();
    Organization::query()->whereKey($call->organization_id)->where('name', 'like', 'Inbound %')->delete();
    $call->delete();
});

it('sends no New lead alert when the team\'s own phone calls in, but still alerts for a new caller', function () {
    Http::fake(fn () => Http::response(['objects' => []]));
    $admin = getDefaultAdmin();
    $teammate = User::query()->where('id', '!=', $admin->id)->where('status', 1)->first() ?? $admin;
    $plivo = app(Plivo::class);
    $plivo->savePreferences($teammate->id, ['caller_id' => '+13463445129', 'mode' => 'bridge', 'my_number' => '+17345550101']);
    $own = '+17345550101';
    $stranger = '+1512555'.random_int(1000, 9999);

    $before = DB::table('notifications')->count();
    inboundCall('+13463445129', $own)->assertOk();
    $ownCall = Communication::query()->where('from_number', $own)->latest('id')->first();
    expect(DB::table('notifications')->count())->toBe($before);

    inboundCall('+13463445129', $stranger)->assertOk();
    $call = Communication::query()->where('from_number', $stranger)->latest('id')->first();
    expect(Organization::query()->whereKey($call->organization_id)->value('name'))->toBe('Inbound '.$stranger);

    Organization::query()->whereIn('id', [$call->organization_id, $ownCall->organization_id])->where('name', 'like', 'Inbound %')->delete();
    Communication::query()->whereIn('id', [$call->id, $ownCall->id])->delete();
});
