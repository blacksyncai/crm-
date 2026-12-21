<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\RealEstate\Geo;
use Webkul\Workspace\RealEstate\PropertySearch;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\Registry;
use Webkul\Workspace\RealEstate\Providers\RentCast;
use Webkul\Workspace\RealEstate\Underwriting;

uses(DatabaseTransactions::class);

function reUser(string $type = 'all', array $permissions = []): User
{
    $role = Role::create(['name' => 're-'.uniqid(), 'description' => 'test', 'permission_type' => $type, 'permissions' => $type === 'all' ? null : $permissions]);

    return User::create(['name' => 'RE '.uniqid(), 'email' => uniqid('re-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);
}

/** A real (non-sample) property, stored through the same code path a provider uses. Fictional address, no real person. */
function reProperty(array $overrides = []): int
{
    return app(PropertyStore::class)->upsert($overrides['source'] ?? 'csv', array_merge([
        'provider_id' => uniqid('t'), 'address_line' => '42 Fixture Rd', 'city' => 'Testville', 'state' => 'IN', 'zip' => '46999', 'county' => 'Fixture',
        'lat' => 39.70, 'lng' => -86.10, 'property_type' => 'Single Family', 'beds' => 3, 'baths' => 2, 'sqft' => 1500, 'owner_names' => ['Fixture Owner'], 'owner_type' => 'individual',
        'owner_occupied' => false, 'last_sale_date' => now()->subYears(16)->toDateString(), 'last_sale_price' => 90000,
        'events' => [
            ['kind' => 'sale', 'event_date' => now()->subYears(16)->toDateString(), 'price' => 90000],
            ['kind' => 'transfer', 'event_date' => now()->subYears(5)->toDateString(), 'price' => null],
        ],
    ], $overrides), ! empty($overrides['demo']));
}

beforeEach(function () {
    DB::table('re_properties')->delete();
    DB::table('re_lists')->delete();
    DB::table('re_provider_usage')->delete();
    config(['workspace.real_estate.keys.rentcast' => null, 'workspace.real_estate.enabled' => true]);
});

it('calculates the deal from editable assumptions, the same way every time', function () {
    $r = Underwriting::calculate(['purchase_price' => '80,000', 'buyer_price' => '$95,000', 'wholesale_costs' => 2500, 'arv' => 144000, 'repair_cost' => 25000,
        'repair_contingency_pct' => 10, 'holding_months' => 4, 'holding_cost_monthly' => 900, 'buy_closing_costs' => 3000, 'sell_cost_pct' => 8, 'target_margin_pct' => 15, 'assignment_fee' => 10000]);

    expect($r['gross_spread'])->toBe(15000)
        ->and($r['net_spread'])->toBe(12500)
        ->and($r['buyer_costs']['total'])->toBe(45620)
        ->and($r['buyer_profit'])->toBe(3380)
        ->and($r['max_buyer_price_break_even'])->toBe(98380)
        ->and($r['max_buyer_price_at_target'])->toBe(76780)
        ->and($r['max_purchase_price'])->toBe(64280)
        ->and($r['sensitivity'])->toHaveCount(5)
        ->and($r['sensitivity'][2]['profit']['0'])->toBe(3380)
        ->and($r['missing'])->toBe([]);
    expect(Underwriting::calculate(['purchase_price' => 80000, 'buyer_price' => 95000, 'arv' => 144000, 'repair_cost' => 25000]))->toEqual(Underwriting::calculate(['purchase_price' => 80000, 'buyer_price' => 95000, 'arv' => 144000, 'repair_cost' => 25000]));

    // Unknown inputs stay unknown instead of becoming zero.
    $partial = Underwriting::calculate(['purchase_price' => 80000]);
    expect($partial['gross_spread'])->toBeNull()->and($partial['buyer_profit'])->toBeNull()->and($partial['missing'])->toContain('buyer_price', 'arv', 'repair_cost');
});

it('searches by map bounds and area, keeps sample data apart, and the map agrees with the list', function () {
    $this->actingAs(reUser(), 'user');
    $inside = reProperty();
    $outside = reProperty(['address_line' => '9 Far Away Rd', 'lat' => 41.0, 'lng' => -80.0]);
    $sample = reProperty(['address_line' => '1 Sample Ave (Sample)', 'demo' => true, 'source' => 'demo']);

    $res = $this->getJson(route('admin.workspace.real_estate.search', ['bbox' => '-86.2,39.6,-86.0,39.8']))->assertOk();
    expect($res->json('count'))->toBe(1)->and(collect($res->json('points'))->pluck('id')->all())->toBe([$inside])->and(collect($res->json('rows'))->pluck('id')->all())->toBe([$inside]);
    // The map payload carries no owner names or mailing addresses.
    expect(json_encode($res->json('points')))->not->toContain('Fixture Owner');

    $this->getJson(route('admin.workspace.real_estate.search', ['bbox' => '-86.2,39.6,-86.0,39.8', 'sample' => 1]))->assertJsonPath('count', 1)->assertJsonPath('rows.0.id', $sample);
    $this->getJson(route('admin.workspace.real_estate.search', ['bbox' => '-86.2,39.6,-86.0,39.8', 'held_min' => 20]))->assertJsonPath('count', 0);
    $this->getJson(route('admin.workspace.real_estate.search', ['bbox' => '-86.2,39.6,-86.0,39.8', 'held_min' => 15, 'absentee' => 1]))->assertJsonPath('count', 1);

    $ring = [[-86.2, 39.6], [-86.0, 39.6], [-86.0, 39.8], [-86.2, 39.8]];
    $this->postJson(route('admin.workspace.real_estate.area'), ['ring' => $ring])->assertOk()->assertJsonPath('ids', [$inside]);
    $this->postJson(route('admin.workspace.real_estate.area'), ['circle' => ['lat' => 41.0, 'lng' => -80.0, 'miles' => 1]])->assertJsonPath('ids', [$outside]);
    $this->postJson(route('admin.workspace.real_estate.area'), ['ring' => [[0, 0]]])->assertStatus(422);
    expect(Geo::contains($ring, -86.1, 39.7))->toBeTrue()->and(Geo::contains($ring, -85.0, 39.7))->toBeFalse();
});

it('shows recorded sales apart from transfers, unknown apart from zero, and equity as unknown', function () {
    $this->actingAs(reUser(), 'user');
    $id = reProperty();

    $p = $this->getJson(route('admin.workspace.real_estate.show', $id))->assertOk();
    expect($p->json('history.recorded_sales'))->toBe(1)->and($p->json('history.transfers'))->toBe(1)
        ->and($p->json('equity.value'))->toBeNull();
    $facts = collect($p->json('facts'))->keyBy('key');
    expect($facts['est_value']['kind'])->toBe('missing')->and($facts['est_value']['value'])->toBeNull()
        ->and($facts['last_sale_price']['kind'])->toBe('observed')->and($facts['last_sale_price']['source'])->toBe('csv')
        ->and($facts['owner_names']['value'])->toBe(['Fixture Owner']);
    expect(collect($p->json('score.reasons'))->pluck('field'))->toContain('last_sale_date', 'owner_occupied');
});

it('keeps a value a person typed over provider data and shows the conflict', function () {
    $this->actingAs(reUser(), 'user');
    $id = reProperty(['provider_id' => 'same']);
    $this->patchJson(route('admin.workspace.real_estate.correct', $id), ['field' => 'beds', 'value' => 4])->assertOk();
    reProperty(['provider_id' => 'same', 'beds' => 3]);

    $beds = collect($this->getJson(route('admin.workspace.real_estate.show', $id))->json('facts'))->firstWhere('key', 'beds');
    expect((float) $beds['value'])->toBe(4.0)->and($beds['source'])->toBe('manual')->and($beds['conflicts'][0]['source'])->toBe('csv');
});

it('saves a property to the CRM as a lead, contact and opportunity, adds a task, and survives a reload', function () {
    $this->actingAs(reUser(), 'user');
    $id = reProperty();

    $res = $this->postJson(route('admin.workspace.real_estate.save', $id), ['contact' => ['name' => 'Fixture Owner', 'phone' => '+13175559'.random_int(100, 999)], 'deal' => true, 'value' => 120000])->assertOk();
    $row = DB::table('re_properties')->find($id);
    expect($row->organization_id)->toBe($res->json('company_id'))->and($row->person_id)->toBe($res->json('person_id'))->and($row->opportunity_id)->not->toBeNull()->and($row->saved_at)->not->toBeNull();
    expect(DB::table('organizations')->where('id', $row->organization_id)->value('name'))->toContain('42 Fixture Rd')
        ->and((float) DB::table('leads')->where('id', $row->opportunity_id)->value('lead_value'))->toBe(120000.0);

    // Saving again does not duplicate anything.
    $this->postJson(route('admin.workspace.real_estate.save', $id), ['contact' => ['name' => 'Fixture Owner'], 'deal' => true])->assertOk()->assertJsonPath('opportunity_id', $row->opportunity_id);

    $task = $this->postJson(route('admin.workspace.real_estate.task', $id), ['title' => 'Call about 42 Fixture Rd'])->assertOk()->json('task_id');
    expect(DB::table('activities')->where('id', $task)->value('title'))->toBe('Call about 42 Fixture Rd');
    $this->getJson(route('admin.workspace.real_estate.show', $id))->assertJsonPath('crm.saved', true)->assertJsonPath('crm.contact', 'Fixture Owner');
});

it('builds lists and exports them without sample rows and with spreadsheet formulas neutralised', function () {
    $this->actingAs(reUser(), 'user');
    $real = reProperty(['address_line' => '=HYPERLINK("x")']);
    $sample = reProperty(['address_line' => '1 Sample Ave (Sample)', 'demo' => true, 'source' => 'demo']);

    $list = $this->postJson(route('admin.workspace.real_estate.lists.store'), ['name' => 'Long held', 'ids' => [$real, $sample, $real]])->assertOk();
    expect($list->json('added'))->toBe(2);
    $this->postJson(route('admin.workspace.real_estate.lists.add', $list->json('id')), ['ids' => [$real]])->assertJsonPath('added', 0);
    $this->getJson(route('admin.workspace.real_estate.search', ['bbox' => '-87,39,-85,40', 'list' => $list->json('id')]))->assertJsonPath('count', 1);

    $csv = $this->get(route('admin.workspace.real_estate.lists.export', $list->json('id')))->assertOk()->streamedContent();
    expect($csv)->toContain("'=HYPERLINK")->not->toContain('Sample Ave')->toContain('owner_names');
});

it('only drafts outreach for contacts with recorded consent and no do-not-call entry, and never calls', function () {
    $this->actingAs(reUser(), 'user');
    $ok = reProperty(['address_line' => '1 Consent St']);
    $noConsent = reProperty(['address_line' => '2 No Consent St']);
    $dnc = reProperty(['address_line' => '3 Opted Out St']);
    $sample = reProperty(['address_line' => '4 Sample St (Sample)', 'demo' => true, 'source' => 'demo']);
    foreach ([[$ok, '+13175550101'], [$noConsent, '+13175550102'], [$dnc, '+13175550103']] as [$id, $phone]) {
        $this->postJson(route('admin.workspace.real_estate.save', $id), ['contact' => ['name' => 'Owner '.$id, 'phone' => $phone]])->assertOk();
    }
    foreach ([$ok, $dnc] as $id) {
        $this->postJson(route('admin.workspace.real_estate.consent', $id), ['source' => 'Seller web form', 'obtained_at' => now()->subDay()->toDateString(), 'scope' => 'calls_ai_voice'])->assertOk();
    }
    DB::table('workspace_suppressions')->insert(['account_key' => 'crm', 'kind' => 'phone', 'value' => '+13175550103', 'created_at' => now()]);

    $preview = $this->postJson(route('admin.workspace.real_estate.outreach.preview'), ['ids' => [$ok, $noConsent, $dnc, $sample]])->assertOk();
    expect(collect($preview->json('included'))->pluck('property_id')->all())->toBe([$ok])
        ->and($preview->json('reasons'))->toMatchArray(['No recorded consent' => 1, 'Do not call / opted out' => 1, 'Sample data' => 1])
        ->and(json_encode($preview->json('included')))->not->toContain('3175550101');

    $draft = $this->postJson(route('admin.workspace.real_estate.outreach.draft'), ['name' => 'Test', 'campaign_type' => 'acquisition', 'ids' => [$ok, $noConsent]])->assertOk();
    expect($draft->json('status'))->toBe('draft')->and($draft->json('included'))->toBe(1);
});

it('asks before a paid RentCast lookup, maps its fields, records usage and stops at the monthly limit', function () {
    $this->actingAs(reUser(), 'user');
    // Without RentCast the free Census lookup is used instead; it never calls RentCast.
    Http::fake(['geocoding.geo.census.gov/*' => Http::response(['result' => ['addressMatches' => []]])]);
    $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '42 Fixture Rd, Testville, IN'])->assertNotFound();
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'rentcast'));

    config(['workspace.real_estate.keys.rentcast' => 'test-key']);
    Http::fake(['api.rentcast.io/v1/properties*' => Http::response([[
        'id' => 'rc-1', 'addressLine1' => '42 Fixture Rd', 'city' => 'Testville', 'state' => 'IN', 'zipCode' => '46999', 'county' => 'Fixture', 'latitude' => 39.7, 'longitude' => -86.1,
        'propertyType' => 'Single Family', 'bedrooms' => 3, 'bathrooms' => 2, 'squareFootage' => 1500, 'assessorID' => '49-01-02', 'lastSaleDate' => '2009-05-01T00:00:00.000Z', 'lastSalePrice' => 90000,
        'taxAssessments' => ['2025' => ['year' => 2025, 'value' => 110000]], 'history' => ['2009-05-01' => ['event' => 'Sale', 'date' => '2009-05-01T00:00:00.000Z', 'price' => 90000]],
        'owner' => ['names' => ['Fixture Owner'], 'type' => 'Individual'], 'ownerOccupied' => false,
    ]])]);

    $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '42 Fixture Rd, Testville, IN'])->assertOk()->assertJsonPath('needs_confirmation', true);
    Http::assertNothingSent();

    $id = $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '42 Fixture Rd, Testville, IN', 'confirm' => true])->assertOk()->json('id');
    Http::assertSent(fn (Request $r) => $r->hasHeader('X-Api-Key', 'test-key') && str_contains($r->url(), 'address='));
    $p = DB::table('re_properties')->find($id);
    expect($p->apn)->toBe('49-01-02')->and($p->last_sale_date)->toBe('2009-05-01')->and((int) $p->assessed_value)->toBe(110000)->and((bool) $p->owner_occupied)->toBeFalse()
        ->and($p->est_value)->toBeNull()
        ->and(Registry::usedThisMonth('rentcast'))->toBe(1);

    DB::table('workspace_connections')->insert(['kind' => Registry::KIND, 'provider' => 'rentcast', 'credentials' => encrypt(json_encode([]), false), 'data' => json_encode(['monthly_limit' => 1]), 'status' => 'connected', 'created_at' => now(), 'updated_at' => now()]);
    $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '42 Fixture Rd, Testville, IN', 'confirm' => true])->assertStatus(429);
    Http::assertSentCount(1);
});

it('maps RentCast valuation comparables as asking-price listings, not sales', function () {
    config(['workspace.real_estate.keys.rentcast' => 'test-key']);
    Http::fake(['api.rentcast.io/v1/avm/value*' => Http::response(['price' => 150000, 'priceRangeLow' => 140000, 'priceRangeHigh' => 160000,
        'comparables' => [['formattedAddress' => '1 Comp St', 'price' => 149000, 'squareFootage' => 1400, 'distance' => 0.31, 'status' => 'Inactive', 'listedDate' => '2026-01-01']]])]);

    $v = app(RentCast::class)->valuation(['full_address' => '42 Fixture Rd, Testville, IN 46999']);
    expect($v['value'])->toBe(150000)->and($v['comps'][0]['basis'])->toBe('listing')->and($v['comps'][0]['distance_mi'])->toBe(0.31);
});

it('limits Real Estate to permitted roles, hides owners without permission, and can be turned off', function () {
    $id = reProperty();
    $viewer = reUser('custom', ['workspace', 'workspace.real_estate']);
    $this->actingAs($viewer, 'user');
    $this->get(route('admin.workspace.real_estate.index'))->assertOk();
    $facts = collect($this->getJson(route('admin.workspace.real_estate.show', $id))->assertOk()->json('facts'))->pluck('key');
    expect($facts)->not->toContain('owner_names')->not->toContain('owner_mailing');
    $this->postJson(route('admin.workspace.real_estate.save', $id), ['contact' => ['name' => 'X']])->assertStatus(401);
    $this->get(route('admin.workspace.real_estate.settings'))->assertStatus(401);

    $nobody = reUser('custom', ['workspace']);
    $this->actingAs($nobody, 'user');
    $this->getJson(route('admin.workspace.real_estate.search'))->assertStatus(401);

    $this->actingAs(reUser(), 'user');
    config(['workspace.real_estate.enabled' => false]);
    $this->get(route('admin.workspace.real_estate.index'))->assertNotFound();
});

it('versions deal analyses and needs approval before an offer is recorded', function () {
    $this->actingAs(reUser(), 'user');
    $id = reProperty();
    $this->get(route('admin.workspace.real_estate.analyze', $id))->assertOk()->assertSee('Projected numbers', false);

    $v = $this->postJson(route('admin.workspace.real_estate.analysis.store', $id), ['inputs' => ['purchase_price' => 80000, 'buyer_price' => 95000]])->assertOk();
    expect($v->json('version'))->toBe(1)->and($v->json('results.gross_spread'))->toBe(15000);
    $analysis = DB::table('re_deal_analyses')->where('property_id', $id)->value('id');
    $this->putJson(route('admin.workspace.real_estate.analysis.status', [$id, $analysis]), ['status' => 'offer_sent'])->assertStatus(422);
    $this->putJson(route('admin.workspace.real_estate.analysis.status', [$id, $analysis]), ['status' => 'approved'])->assertOk();
    $this->putJson(route('admin.workspace.real_estate.analysis.status', [$id, $analysis]), ['status' => 'offer_sent'])->assertOk();
    $this->postJson(route('admin.workspace.real_estate.analysis.store', $id), ['inputs' => ['purchase_price' => 82000]])->assertJsonPath('version', 2);
});

it('loads and removes clearly labelled sample data', function () {
    $this->actingAs(reUser(), 'user');
    $this->postJson(route('admin.workspace.real_estate.sample.load'))->assertOk();
    expect(DB::table('re_properties')->where('is_demo', true)->count())->toBe(168)
        ->and(DB::table('re_properties')->where('is_demo', true)->where('address_line', 'not like', '%(Sample)')->count())->toBe(0)
        ->and(PropertySearch::query([])->count())->toBe(0);
    $this->delete(route('admin.workspace.real_estate.sample.remove'))->assertRedirect();
    expect(DB::table('re_properties')->where('is_demo', true)->count())->toBe(0);
});

it('places an address for free with the Census lookup when RentCast is not connected', function () {
    $this->actingAs(reUser(), 'user');
    $match = ['result' => ['addressMatches' => [[
        'matchedAddress' => '100 FIXTURE ST NW, TESTVILLE, IN, 46999',
        'coordinates' => ['x' => -86.1, 'y' => 39.7],
        'addressComponents' => ['zip' => '46999', 'city' => 'TESTVILLE', 'state' => 'IN'],
        'geographies' => ['Counties' => [['NAME' => 'Fixture County', 'STATE' => '18', 'COUNTY' => '097']]],
    ]]]];
    Http::fake(['geocoding.geo.census.gov/*' => Http::sequence()->push($match)->push($match)->push(['result' => ['addressMatches' => []]])]);

    $res = $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '100 Fixture St NW, Testville IN'])->assertOk();
    expect($res->json('notice'))->toContain('free US Census')
        ->and($res->json('property.address_line'))->toBe('100 Fixture St NW')
        ->and($res->json('property.source'))->toBe('census');
    $row = DB::table('re_properties')->find($res->json('id'));
    expect($row->fips)->toBe('18097')->and((float) $row->lat)->toBe(39.7)->and((bool) $row->is_demo)->toBeFalse()
        ->and(DB::table('re_provider_usage')->where('provider', 'rentcast')->where('created_at', '>=', now()->subMinute())->count())->toBe(0);

    // Same address again: no duplicate.
    $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '100 Fixture St NW, Testville IN'])->assertOk()->assertJsonPath('id', $res->json('id'));

    $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '1 Nowhere Lane, Atlantis'])->assertNotFound();
});

it('offers the free lookup next to a paid RentCast lookup and falls back to it when RentCast has no record', function () {
    $this->actingAs(reUser(), 'user');
    config(['workspace.real_estate.keys.rentcast' => 'test-key-not-real']);
    Http::fake([
        'api.rentcast.io/*' => Http::response([], 200),
        'geocoding.geo.census.gov/*' => Http::response(['result' => ['addressMatches' => [['matchedAddress' => '7 FIXTURE AVE, TESTVILLE, IN, 46999', 'coordinates' => ['x' => -86.2, 'y' => 39.6], 'addressComponents' => ['zip' => '46999', 'city' => 'TESTVILLE', 'state' => 'IN'], 'geographies' => ['Counties' => []]]]]]),
    ]);

    $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '7 Fixture Ave, Testville IN'])->assertOk()
        ->assertJsonPath('needs_confirmation', true)->assertJsonStructure(['free_option']);
    $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '7 Fixture Ave, Testville IN', 'free' => true])->assertOk()->assertJsonPath('property.source', 'census');
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'rentcast'));

    $this->postJson(route('admin.workspace.real_estate.lookup'), ['address' => '7 Fixture Ave, Testville IN', 'confirm' => true])->assertOk()->assertJsonPath('property.source', 'census')
        ->assertJsonPath('notice', fn ($n) => str_contains($n, 'RentCast has no record'));
});

it('shows the HUD Fair Market Rent for the property area once a token is added, without ever sending the token to the browser', function () {
    $this->actingAs(reUser(), 'user');
    $id = reProperty(['fips' => null, 'zip' => '46204', 'beds' => 3]);

    $this->getJson(route('admin.workspace.real_estate.rent_benchmark', $id))->assertOk()->assertJsonPath('configured', false);

    config(['workspace.real_estate.keys.hud' => 'hud-test-token-not-real']);
    Cache::forget('re:hud-fmr:18097:'.now()->year);
    Cache::forget('re:census-county:39.7,-86.1');
    Http::fake([
        'geocoding.geo.census.gov/*' => Http::response(['result' => ['geographies' => ['Counties' => [['NAME' => 'Fixture County', 'STATE' => '18', 'COUNTY' => '097']]]]]),
        'www.huduser.gov/*' => Http::response(['data' => ['area_name' => 'Fixture Metro', 'year' => '2026', 'smallarea_status' => '1', 'basicdata' => [
            ['zip_code' => 'MSA level', 'Efficiency' => 900, 'One-Bedroom' => 1000, 'Two-Bedroom' => 1200, 'Three-Bedroom' => 1500, 'Four-Bedroom' => 1700],
            ['zip_code' => '46204', 'Efficiency' => 1010, 'One-Bedroom' => 1110, 'Two-Bedroom' => 1310, 'Three-Bedroom' => 1650, 'Four-Bedroom' => 1900],
        ]]]),
    ]);

    $res = $this->getJson(route('admin.workspace.real_estate.rent_benchmark', $id))->assertOk();
    expect($res->json('benchmark.for_beds'))->toBe(1650)
        ->and($res->json('benchmark.zip'))->toBe('46204')
        ->and($res->json('benchmark.note'))->toContain('not this property')
        ->and(DB::table('re_properties')->find($id)->fips)->toBe('18097');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'fmr/data/1809799999') && $r->hasHeader('Authorization', 'Bearer hud-test-token-not-real'));

    $html = $this->get(route('admin.workspace.real_estate.index'))->getContent();
    expect($html)->not->toContain('hud-test-token-not-real');
    $this->get(route('admin.workspace.real_estate.settings'))->assertOk()->assertSee('Built in · free')->assertSee('HUD Fair Market Rents');
});
