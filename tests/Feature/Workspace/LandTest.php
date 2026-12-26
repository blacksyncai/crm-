<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\RealEstate\Estates\EstateListImporter;
use Webkul\Workspace\RealEstate\Land;
use Webkul\Workspace\RealEstate\Pipelines;
use Webkul\Workspace\RealEstate\PropertySearch;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\WayneCountyAssessor;
use Webkul\Workspace\RealEstate\Wholesaling;

uses(DatabaseTransactions::class);

/** A made-up city roll: two vacant lots, a house and a vacant industrial lot. No real parcels or people. */
function landRoll(): string
{
    $dir = sys_get_temp_dir().'/wayne-land-'.uniqid();
    mkdir($dir);
    $head = ['Parcels.pnum', 'ParcelMaster.totalacres', 'Parcels.propclass', 'Parcels.propstatus', 'ParcelMaster.lastSalePrice', 'ParcelMaster.lastSaleDate', 'ParcelMaster.esttcv',
        'ParcelReadonly.ass_1', 'ParcelReadonly.mborsev_1', 'ParcelMaster.landvalue', 'ParcelMaster.frontage', 'ParcelMaster.ownername1', 'ParcelMaster.ownercity', 'ParcelMaster.ownerstate',
        'ParcelMaster.ownerstreetaddr', 'ParcelMaster.ownerzip', 'ParcelMaster.propstreetcombined', 'ParcelMaster.propzip'];
    $rows = [
        ['88 001 01 0010 000', '0.230', '402', 'Active', '4000', '2010-05-01', '9000', '4500', '4500', '9000', '40', 'PRAIRIE, DANA', 'TUCSON', 'AZ', '1 FIXTURE WAY', '85701', '100 FIXTURE ST', '48999'],
        ['88 001 01 0012 000', '0.115', '402', 'Active', '2500', now()->subMonths(6)->toDateString(), '6000', '3000', '3000', '6000', '30', 'LOTBUYER HOLDINGS LLC', 'DETROIT', 'MI', '9 TEST AVE', '48999', '104 FIXTURE ST', '48999'],
        ['88 001 01 0014 000', '0.100', '401', 'Active', '0', '', '60000', '30000', '30000', '5000', '30', 'HOMEOWNER, PAT', 'FIXTUREVILLE', 'MI', '108 FIXTURE ST', '48999', '108 FIXTURE ST', '48999'],
        ['88 002 01 0001 000', '5.000', '302', 'Active', '0', '', '50000', '25000', '25000', '50000', '200', 'ACME TEST CORP', 'CHICAGO', 'IL', '5 SAMPLE RD', '60601', '500 SAMPLE RD', '48998'],
    ];
    $fh = fopen($dir.'/fixtureville-city.csv', 'w');
    fputcsv($fh, $head);
    foreach ($rows as $row) {
        fputcsv($fh, $row);
    }
    fclose($fh);
    app()->instance(WayneCountyAssessor::class, new WayneCountyAssessor($dir));

    return $dir;
}

function landSold(array $rows): void
{
    $script = tempnam(sys_get_temp_dir(), 'ld');
    file_put_contents($script, "#!/bin/sh\ncat >/dev/null\ncat <<'JSON'\n".json_encode(['rows' => $rows])."\nJSON\n");
    chmod($script, 0755);
    config(['workspace.real_estate.homeharvest.python' => $script]);
    Cache::flush();
}

beforeEach(function () {
    config(['workspace.real_estate.enabled' => true]);
    app(Pipelines::class)->install('wholesaling');
    Wholesaling::forget();
    Wholesaling::setEnabled(true, null);
    auth()->guard('user')->setUser(getDefaultAdmin());
    // The Census batch answers by the ids it was sent: only 100 Fixture St is placed.
    Http::fake(['geocoding.geo.census.gov/*' => function ($request) {
        preg_match_all('/^"(\d+)","([^"]*)"/m', $request->body(), $m, PREG_SET_ORDER);

        return Http::response(implode("\n", array_map(fn ($r) => $r[2] === '100 Fixture St' ? "\"{$r[1]}\",\"{$r[2]}\",\"Match\",\"Exact\",\"100 FIXTURE ST\",\"-83.1,42.3\",\"1\",\"L\"" : "\"{$r[1]}\",\"{$r[2]}\",\"No_Match\"", $m)));
    }]);
});

afterEach(fn () => Wholesaling::forget());

it('reads vacant classes as land with their use', function () {
    expect(WayneCountyAssessor::landUse('402'))->toBe('residential')->and(WayneCountyAssessor::landUse('102'))->toBe('agricultural')
        ->and(WayneCountyAssessor::landUse('502'))->toBe('timber')->and(WayneCountyAssessor::landUse('401'))->toBeNull();
    $record = (new WayneCountyAssessor(sys_get_temp_dir()))->normalise(['Parcels.propclass' => '402', 'ParcelMaster.totalacres' => '0.5'], 'Fixtureville');
    expect($record['property_type'])->toBe('Land')->and($record['extra']['land_use'])->toBe('residential');
    expect(Land::outOfState(['state' => 'AZ']))->toBeTrue()->and(Land::outOfState(['state' => 'MI']))->toBeFalse()->and(Land::outOfState([]))->toBeNull()
        ->and(Land::band(0.23))->toBe([0, 0.5])->and(Land::band(7.0))->toBe([5, 10])->and(Land::offer(41000, 25))->toBe(10300);
});

it('brings a city’s vacant lots in from the roll with land facts, markers and map points, and only lots', function () {
    landRoll();
    $report = Land::importCity('Fixtureville');
    expect($report['found'])->toBe(3)->and($report['created'])->toBe(3)->and($report['mapped'])->toBe(1)->and($report['by_use'])->toBe(['residential' => 2, 'industrial' => 1]);

    $lot = DB::table('re_properties')->where('provider_id', 'parcel:88001010010000')->first();
    $facts = Land::facts($lot);
    expect($lot->property_type)->toBe('Land')->and((float) $lot->lat)->toBe(42.3)->and($facts['acres'])->toBe(0.23)->and($facts['frontage_ft'])->toBe(40)
        ->and($facts['use'])->toBe('residential')->and($facts['out_of_state'])->toBeTrue()->and(json_decode($lot->distress, true))->toHaveKey('out_of_state');
    expect(DB::table('re_properties')->where('provider_id', 'parcel:88001010014000')->exists())->toBeFalse();

    // Filters and one-tap lists.
    $ids = fn (array $f) => PropertySearch::query(PropertySearch::filters($f))->whereIn('p.apn', ['88 001 01 0010 000', '88 001 01 0012 000', '88 002 01 0001 000'])->pluck('p.apn')->sort()->values()->all();
    expect($ids(['quick' => 'land_vacant']))->toHaveCount(3)
        ->and($ids(['quick' => 'land_out_of_state']))->toBe(['88 001 01 0010 000', '88 002 01 0001 000'])
        ->and($ids(['land' => 1, 'min_acres' => 1]))->toBe(['88 002 01 0001 000'])
        ->and($ids(['land' => 1, 'land_use' => ['residential'], 'max_acres' => 0.2]))->toBe(['88 001 01 0012 000'])
        ->and($ids(['land' => 1, 'company_owner' => 1]))->toBe(['88 001 01 0012 000', '88 002 01 0001 000'])
        ->and($ids(['land' => 1, 'max_per_acre' => 40000]))->toBe(['88 001 01 0010 000', '88 002 01 0001 000']);

    // A second run refreshes instead of doubling.
    expect(Land::importCity('Fixtureville')['refreshed'])->toBe(3);
    // Narrowed by ZIP and owner state.
    expect(Land::importCity('Fixtureville', 500, false, ['zips' => ['48999'], 'out_of_state' => true])['found'])->toBe(1);
});

it('prices a lot from sold land in its acreage band and falls back to twice the assessed value', function () {
    landRoll();
    Land::importCity('Fixtureville');
    $lot = DB::table('re_properties')->where('provider_id', 'parcel:88001010010000')->first();
    $sold = fn ($price, $acres, $id) => ['property_id' => $id, 'full_street_line' => $id.' Sold Ln', 'city' => 'Fixtureville', 'state' => 'MI', 'zip_code' => '48999', 'status' => 'SOLD',
        'sold_price' => $price, 'last_sold_date' => now()->subMonths(3)->toDateString(), 'lot_sqft' => (int) round($acres * 43560), 'style' => 'LAND'];
    // $/acre in band (under ½ acre): 40,000, 50,000, 60,000 → median 50,000 × 0.23 = 11,500. The 10-acre sale is out of band.
    // A sale in another state (Realtor.com misreading a street name) is dropped.
    landSold([$sold(8000, 0.2, 1), $sold(10000, 0.2, 2), $sold(12000, 0.2, 3), $sold(500000, 10, 4), ['state' => 'FL'] + $sold(900000, 0.2, 9)]);
    $price = test()->actingAs(getDefaultAdmin(), 'user')->getJson(route('admin.workspace.real_estate.land.price', $lot->id).'?pct=20')->assertOk();
    expect($price->json('per_acre'))->toBe(50000)->and($price->json('market_value'))->toBe(11500)->and($price->json('offer'))->toBe(2300)->and($price->json('used'))->toBe(3);
    expect(Land::facts(DB::table('re_properties')->find($lot->id))['offer'])->toBe(2300);

    // Lots that sold with a new house on them read as land: far above the county value, the offer works from the county figure.
    landSold([$sold(150000, 0.2, 5), $sold(160000, 0.2, 6), $sold(160000, 0.2, 7)]);
    $high = Land::comps(DB::table('re_properties')->find($lot->id));
    expect($high['market_value'])->toBe(9000)->and($high['comps_value'])->toBeGreaterThan(27000)->and($high['warning'])->toContain('far above')
        ->and($high['used'])->toBe(2);

    landSold([]);
    $none = Land::comps(DB::table('re_properties')->find($lot->id));
    expect($none['per_acre'])->toBeNull()->and($none['market_value'])->toBe(9000)->and($none['offer'])->toBe(2300);
});

it('puts a lot on the Wholesaling pipeline tagged land, once, and exports a letter with the offer', function () {
    landRoll();
    Land::importCity('Fixtureville');
    $lot = DB::table('re_properties')->where('provider_id', 'parcel:88001010010000')->first();
    Land::remember($lot->id, ['market_value' => 11500, 'offer' => 2900]);

    $first = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.real_estate.land.pipeline', $lot->id))->assertOk();
    $deal = DB::table('leads')->find($first->json('deal_id'));
    expect($first->json('added'))->toBeTrue()->and((float) $deal->lead_value)->toBe(2900.0)->and($deal->lead_pipeline_id)->toBe(Wholesaling::pipeline()->id)
        ->and(DB::table('lead_tags')->join('tags', 'tags.id', '=', 'lead_tags.tag_id')->where('lead_id', $deal->id)->pluck('tags.name')->all())->toContain('land')
        ->and(DB::table('persons')->where('id', DB::table('re_properties')->find($lot->id)->person_id)->value('name'))->toBe('Prairie, Dana');
    $again = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.real_estate.land.pipeline', $lot->id))->assertOk();
    expect($again->json('deal_id'))->toBe($deal->id)->and($again->json('added'))->toBeFalse();

    $list = DB::table('re_lists')->insertGetId(['name' => 'Land test', 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('re_list_members')->insert(['list_id' => $list, 'property_id' => $lot->id, 'created_at' => now()]);
    $csv = test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.real_estate.land.letters', $list))->assertOk()->streamedContent();
    $lines = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
    $row = array_combine($lines[0], $lines[1]);
    expect($row['owner_name'])->toBe('Prairie, Dana')->and($row['mail_state'])->toBe('AZ')->and($row['offer_amount'])->toBe('2900')->and($row['acres'])->toBe('0.23')
        ->and($row['out_of_state_owner'])->toBe('yes');
});

it('finds land buyers in a ZIP and the neighbors of a lot from the roll', function () {
    landRoll();
    Land::importCity('Fixtureville');
    $buyers = Land::recentBuyers('Fixtureville', '48999');
    expect($buyers)->toHaveCount(1)->and($buyers[0]['name'])->toBe('Lotbuyer Holdings LLC')->and($buyers[0]['company'])->toBeTrue();

    $lot = DB::table('re_properties')->where('provider_id', 'parcel:88001010010000')->first();
    $neighbors = Land::adjacentOwners($lot);
    expect(array_column($neighbors, 'address'))->toBe(['104 Fixture St', '108 Fixture St'])->and($neighbors[0]['vacant'])->toBeTrue();

    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.real_estate.land.buyers', ['city' => 'Fixtureville', 'zip' => '48999']))->assertOk()->assertSee('Lotbuyer Holdings LLC');
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.real_estate.land'))->assertOk()->assertSee('Bring in vacant land')->assertSee('Out-of-state land owners');
});

it('labels vacant forfeited-list parcels as land with inherited and delinquent markers, and tags their deal', function () {
    $dir = landRoll();
    $list = $dir.'/list.csv';
    file_put_contents($list, "address,city,parcel_id,decedent,estate_contact_or_heir,free_and_clear,liens_named,score,notes\n"
        ."100 Fixture St,Fixtureville,88001010010000,Robin Sample,Jo Sample,yes,0,9,vacant lot\n"
        ."108 Fixture St,Fixtureville,88001010014000,Lee Sample,,unknown,0,5,house\n");
    (new EstateListImporter(app(PropertyStore::class), app(WayneCountyAssessor::class)))->run($list, true, getDefaultAdmin());

    $lot = DB::table('re_properties')->where('source', 'wayne_forfeit')->where('provider_id', 'parcel:88001010010000')->first();
    $house = DB::table('re_properties')->where('source', 'wayne_forfeit')->where('provider_id', 'parcel:88001010014000')->first();
    expect($lot->property_type)->toBe('Land')->and(json_decode($lot->distress, true))->toHaveKeys(['tax_delinquent', 'inherited', 'out_of_state'])
        ->and(Land::facts($lot)['delinquent']['list'])->toContain('forfeited')
        ->and($house->property_type)->toBe('Residential')
        ->and(DB::table('lead_tags')->join('tags', 'tags.id', '=', 'lead_tags.tag_id')->where('lead_id', $lot->opportunity_id)->pluck('tags.name')->all())->toContain('land');
    expect(PropertySearch::query(PropertySearch::filters(['quick' => 'land_inherited']))->where('p.id', $lot->id)->exists())->toBeTrue()
        ->and(PropertySearch::query(PropertySearch::filters(['land' => 1, 'free_clear' => 1]))->where('p.id', $lot->id)->exists())->toBeTrue();

    // Re-labeling from the saved assessment finds the same lot and leaves the house alone.
    $report = Land::tagForfeited(true);
    expect($report['ids'])->toBe([$lot->id]);
});
