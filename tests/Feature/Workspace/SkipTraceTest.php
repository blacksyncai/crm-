<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Webkul\Workspace\RealEstate\PropertyStore;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['workspace.dataskip.key' => 'pc_test_key', 'workspace.dataskip.passcode_hash' => Hash::make('9999')]);
    RateLimiter::clear('skip-passcode:'.getDefaultAdmin()->id);
});

function skipProperty(array $o = []): int
{
    return app(PropertyStore::class)->upsert('csv', array_merge(['provider_id' => uniqid('sk'), 'address_line' => '44 Pine St', 'city' => 'Bridgewater', 'state' => 'MA', 'zip' => '02324',
        'lat' => 41.99, 'lng' => -70.97, 'owner_names' => ['Skip Fixture Owner'], 'owner_type' => 'individual'], $o), false);
}

it('uses free CRM data first and never calls DataSkip without paid and the passcode', function () {
    Http::fake();
    $this->actingAs(getDefaultAdmin(), 'user');
    $id = skipProperty();
    $this->postJson(route('admin.workspace.real_estate.skip', $id))->assertOk()->assertJson(['result' => null, 'paid_available' => true]);

    $person = DB::table('persons')->insertGetId(['name' => 'Skip Fixture Owner', 'contact_numbers' => json_encode([['value' => '+15085550100', 'label' => 'mobile']]), 'emails' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
    $this->postJson(route('admin.workspace.real_estate.skip', $id))->assertOk()->assertJsonPath('result.source', 'crm')->assertJsonPath('result.phones.0.number', '+15085550100');

    $this->postJson(route('admin.workspace.real_estate.skip', $id), ['paid' => true])->assertStatus(423);
    $this->postJson(route('admin.workspace.real_estate.skip', $id), ['paid' => true, 'passcode' => '1234'])->assertStatus(423);
    Http::assertNothingSent();
    expect(DB::table('re_skip_traces')->count())->toBe(0);
});

it('runs a paid DataSkip lookup with the passcode, flags do-not-call numbers and never pays twice', function () {
    Http::fake(['app.dataskip.io/api/v1/skip-trace' => Http::response(['success' => true, 'found' => true, 'charged' => 4,
        'contact' => ['fullName' => 'Jane Fixture', 'mailingAddress' => '1 Elsewhere Ave', 'mailingCity' => 'Boston', 'mailingState' => 'MA', 'mailingZip' => '02101'],
        'phones' => [['number' => '5085554415', 'type' => 'landline', 'dnc' => true], ['number' => '5085550182', 'type' => 'mobile', 'dnc' => false]], 'emails' => ['jane@example.com']])]);
    $this->actingAs(getDefaultAdmin(), 'user');
    $person = DB::table('persons')->insertGetId(['name' => 'Linked Contact', 'contact_numbers' => json_encode([]), 'emails' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
    $id = skipProperty(['owner_names' => ['Nobody Known']]);
    DB::table('re_properties')->where('id', $id)->update(['person_id' => $person]);

    $this->postJson(route('admin.workspace.real_estate.skip', $id), ['paid' => true, 'passcode' => '9999'])->assertOk()
        ->assertJsonPath('result.owner_name', 'Jane Fixture')->assertJsonPath('result.phones.0.number', '+15085550182')->assertJsonPath('result.phones.1.dnc', true)
        ->assertJsonPath('result.charged_cents', 4);
    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer pc_test_key') && $r['address'] === '44 Pine St' && $r['zip'] === '02324');
    $numbers = json_decode(DB::table('persons')->where('id', $person)->value('contact_numbers'), true);
    expect(collect($numbers)->pluck('label')->all())->toContain('landline dnc')->and(json_decode(DB::table('persons')->where('id', $person)->value('emails'), true)[0]['value'])->toBe('jane@example.com');

    // Asking again is free: the earlier lookup comes back without calling DataSkip.
    $this->postJson(route('admin.workspace.real_estate.skip', $id))->assertOk()->assertJsonPath('result.source_label', 'Earlier DataSkip lookup (free)');
    Http::assertSentCount(1);
});

it('records a miss as free and turns paid lookups off without a key', function () {
    Http::fake(['app.dataskip.io/*' => Http::response(['success' => true, 'found' => false, 'contact' => null])]);
    $this->actingAs(getDefaultAdmin(), 'user');
    $id = skipProperty();
    $this->postJson(route('admin.workspace.real_estate.skip', $id), ['paid' => true, 'passcode' => '9999'])->assertOk()->assertJsonPath('result.found', false);
    expect(DB::table('re_skip_traces')->where('property_id', $id)->value('charged_cents'))->toBe(0);

    config(['workspace.dataskip.key' => null]);
    $this->postJson(route('admin.workspace.real_estate.skip', $id))->assertOk()->assertJson(['paid_available' => false]);
    $this->postJson(route('admin.workspace.real_estate.skip', $id), ['paid' => true, 'passcode' => '9999'])->assertStatus(422);
});

it('skip traces a list in bulk, skipping properties that already have free data', function () {
    $a = skipProperty(['address_line' => '1 Bulk Rd']);
    $b = skipProperty(['address_line' => '2 Bulk Rd', 'owner_names' => ['Has Phone Already']]);
    DB::table('persons')->insert(['name' => 'Has Phone Already', 'contact_numbers' => json_encode([['value' => '+15085550199', 'label' => 'mobile']]), 'emails' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
    $list = DB::table('re_lists')->insertGetId(['name' => 'Skip list', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('re_list_members')->insert([['list_id' => $list, 'property_id' => $a, 'created_at' => now()], ['list_id' => $list, 'property_id' => $b, 'created_at' => now()]]);
    Http::fake(['app.dataskip.io/api/v1/skip-trace-bulk' => Http::response(['success' => true, 'total' => 1, 'matched' => 1, 'totalCharged' => 4,
        'results' => [['found' => true, 'charged' => 4, 'contact' => ['fullName' => 'Bulk Owner'], 'phones' => [['number' => '5085550111', 'type' => 'mobile', 'dnc' => false]], 'emails' => []]]])]);
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->postJson(route('admin.workspace.real_estate.lists.skip', $list), ['passcode' => '0000'])->assertStatus(423);
    $this->postJson(route('admin.workspace.real_estate.lists.skip', $list), ['passcode' => '9999'])->assertOk()
        ->assertJson(['looked_up' => 1, 'found' => 1, 'charged_cents' => 4, 'skipped_free' => 1]);
    Http::assertSent(fn (Request $r) => count($r['addresses']) === 1 && $r['addresses'][0]['address'] === '1 Bulk Rd');
});

it('locks paid lookups after five wrong passcodes', function () {
    Http::fake();
    $this->actingAs(getDefaultAdmin(), 'user');
    RateLimiter::clear('skip-passcode:'.getDefaultAdmin()->id);
    $id = skipProperty();
    foreach (range(1, 5) as $i) {
        $this->postJson(route('admin.workspace.real_estate.skip', $id), ['paid' => true, 'passcode' => '000'.$i])->assertStatus(423);
    }
    $this->postJson(route('admin.workspace.real_estate.skip', $id), ['paid' => true, 'passcode' => '9999'])->assertStatus(429);
    RateLimiter::clear('skip-passcode:'.getDefaultAdmin()->id);
    Http::assertNothingSent();
});
