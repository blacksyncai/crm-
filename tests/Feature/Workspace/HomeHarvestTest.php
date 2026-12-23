<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\RealEstate\Providers\HomeHarvest;
use Webkul\Workspace\RealEstate\Providers\Registry;
use Webkul\Workspace\RealEstate\Wholesaling;

uses(DatabaseTransactions::class);

/** Fictional Realtor.com-shaped rows: made-up streets in a made-up town, no real people. */
function harvestRow(array $overrides = []): array
{
    return array_merge([
        'property_id' => uniqid('hh'), 'status' => 'FOR_SALE', 'mls_status' => 'Active', 'style' => 'SINGLE_FAMILY', 'full_street_line' => '12 Fixture Ln', 'unit' => null,
        'city' => 'Testville', 'state' => 'IN', 'zip_code' => '46999', 'county' => 'Fixture', 'fips_code' => '18999', 'latitude' => 39.71, 'longitude' => -86.11,
        'beds' => 3, 'full_baths' => 2, 'half_baths' => 1, 'sqft' => 1800, 'lot_sqft' => 7000, 'year_built' => 1998, 'list_price' => 325000, 'list_date' => '2026-12-01 10:00:00',
        'last_sold_date' => '2015-06-01 00:00:00', 'last_sold_price' => 180000, 'assessed_value' => 240000, 'estimated_value' => 318000, 'days_on_mls' => 21,
        'property_url' => 'https://www.realtor.com/realestateandhomes-detail/12-Fixture-Ln', 'tax_history' => [['year' => 2025, 'tax' => 4100, 'assessment' => ['total' => 240000]]],
    ], $overrides);
}

/** Stands in for Python: a script that answers with the given bridge output, whatever it is asked. */
function fakeHarvest(array $answer): void
{
    $script = tempnam(sys_get_temp_dir(), 'hh');
    file_put_contents($script, "#!/bin/sh\ncat >/dev/null\ncat <<'JSON'\n".json_encode($answer)."\nJSON\n");
    chmod($script, 0755);
    config(['workspace.real_estate.homeharvest.python' => $script]);
    Cache::flush();
}

it('looks up an address free on Realtor.com with its value, facts and listing', function () {
    fakeHarvest(['rows' => [harvestRow()]]);
    $user = reUserHarvest();

    $response = test()->actingAs($user, 'user')->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '12 Fixture Ln, Testville, IN 46999'])->assertOk();

    $property = DB::table('re_properties')->find($response->json('id'));
    expect($property->source)->toBe('homeharvest')
        ->and((float) $property->baths)->toBe(2.5)
        ->and((int) $property->est_value)->toBe(318000)
        ->and($property->listing_status)->toBe('active')
        ->and((int) $property->list_price)->toBe(325000)
        ->and($response->json('notice'))->toContain('Realtor.com');
    expect(DB::table('re_provider_usage')->where('provider', 'homeharvest')->where('status', 'ok')->exists())->toBeTrue();
});

it('pulls expired listings, leaving out rentals and active ones', function () {
    fakeHarvest(['rows' => [
        harvestRow(['full_street_line' => '1 Expired Way', 'status' => 'OFF_MARKET', 'mls_status' => 'Expired', 'list_price' => 410000]),
        harvestRow(['full_street_line' => '2 Pulled Way', 'status' => 'OFF_MARKET', 'mls_status' => 'Withdrawn', 'list_price' => 199000]),
        harvestRow(['full_street_line' => '3 Rental Way', 'status' => 'OFF_MARKET', 'mls_status' => 'Expired', 'list_price' => 1650]),
        harvestRow(['full_street_line' => '4 Sold Way', 'status' => 'OFF_MARKET', 'mls_status' => 'Sold']),
    ]]);

    test()->actingAs(reUserHarvest(), 'user')->postJson(route('admin.workspace.real_estate.listings'), ['location' => 'Testville, IN', 'type' => 'expired', 'days' => 90])
        ->assertOk()->assertJson(['count' => 2, 'center' => [-86.11, 39.71]]);

    expect(DB::table('re_properties')->whereIn('address_line', ['1 Expired Way', '2 Pulled Way'])->pluck('listing_status', 'address_line')->all())
        ->toBe(['1 Expired Way' => 'expired', '2 Pulled Way' => 'withdrawn'])
        ->and(DB::table('re_properties')->whereIn('address_line', ['3 Rental Way', '4 Sold Way'])->exists())->toBeFalse();
});

it('fills in an address-only property for free from the inspector', function () {
    fakeHarvest(['rows' => [harvestRow(['full_street_line' => '77 Census Ct'])]]);
    $id = DB::table('re_properties')->insertGetId(['source' => 'census', 'address_line' => '77 Census Ct', 'city' => 'Testville', 'state' => 'IN', 'zip' => '46999', 'lat' => 39.71, 'lng' => -86.11,
        'is_demo' => 0, 'fields' => '[]', 'created_at' => now(), 'updated_at' => now()]);

    $response = test()->actingAs(reUserHarvest(), 'user')->postJson(route('admin.workspace.real_estate.refresh', $id))->assertOk()->assertJson(['errors' => []]);

    expect((int) $response->json('property.id'))->toBe($id)
        ->and((int) DB::table('re_properties')->where('id', $id)->value('est_value'))->toBe(318000);
});

it('reports a blocked or missing bridge plainly, and needs edit access to pull listings', function () {
    fakeHarvest(['error' => 'RetryError: 403 Forbidden']);
    test()->actingAs(reUserHarvest(), 'user')->postJson(route('admin.workspace.real_estate.listings'), ['location' => 'Testville, IN', 'type' => 'for_sale'])
        ->assertStatus(502)->assertJson(['message' => 'Realtor.com is limiting requests from this server right now. Try again in a few minutes.']);

    config(['workspace.real_estate.homeharvest.python' => '/nonexistent/python']);
    expect(Registry::configured('homeharvest'))->toBeFalse();
    test()->actingAs(reUserHarvest(), 'user')->postJson(route('admin.workspace.real_estate.listings'), ['location' => 'Testville, IN', 'type' => 'for_sale'])->assertStatus(409);

    $viewer = reUserHarvest('custom', ['workspace', 'workspace.real_estate']);
    test()->actingAs($viewer, 'user')->postJson(route('admin.workspace.real_estate.listings'), ['location' => 'Testville, IN', 'type' => 'for_sale'])->assertUnauthorized();
    expect(HomeHarvest::TYPES)->toHaveKey('expired');
});

function reUserHarvest(string $type = 'all', array $permissions = []): User
{
    $role = Role::create(['name' => 'hh-'.uniqid(), 'description' => 'test', 'permission_type' => $type, 'permissions' => $type === 'all' ? null : $permissions]);

    return User::create(['name' => 'HH '.uniqid(), 'email' => uniqid('hh-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);
}

it('pulls foreclosure listings and marks them for wholesaling, and stale listings 90+ days on market', function () {
    config(['workspace.real_estate.enabled' => true]);
    Wholesaling::forget();
    Wholesaling::setEnabled(true, null);
    $script = tempnam(sys_get_temp_dir(), 'hh');
    $seen = $script.'.req';
    file_put_contents($script, "#!/bin/sh\ncat > ".escapeshellarg($seen)."\ncat <<'JSON'\n".json_encode(['rows' => [harvestRow(['full_street_line' => '5 Bank Owned Rd', 'list_price' => 64900])]])."\nJSON\n");
    chmod($script, 0755);
    config(['workspace.real_estate.homeharvest.python' => $script]);
    Cache::flush();

    test()->actingAs(reUserHarvest(), 'user')->postJson(route('admin.workspace.real_estate.listings'), ['location' => 'Detroit, MI', 'type' => 'foreclosure'])
        ->assertOk()->assertJson(['count' => 1, 'message' => '1 foreclosure listing added from Realtor.com.']);
    expect(json_decode(file_get_contents($seen), true))->toMatchArray(['listing_type' => 'for_sale', 'foreclosure' => true]);
    $p = DB::table('re_properties')->where('address_line', '5 Bank Owned Rd')->first();
    expect(json_decode($p->distress, true))->toHaveKey('foreclosure')->and((int) $p->motivation)->toBe(20);

    fakeHarvest(['rows' => [harvestRow(['full_street_line' => '6 Sitting Rd', 'days_on_mls' => 140]), harvestRow(['full_street_line' => '7 Fresh Rd', 'days_on_mls' => 12])]]);
    test()->actingAs(reUserHarvest(), 'user')->postJson(route('admin.workspace.real_estate.listings'), ['location' => 'Detroit, MI', 'type' => 'stale'])->assertOk()->assertJson(['count' => 1]);
    expect(DB::table('re_properties')->where('address_line', '6 Sitting Rd')->exists())->toBeTrue()->and(DB::table('re_properties')->where('address_line', '7 Fresh Rd')->exists())->toBeFalse();
    Wholesaling::forget();
});
