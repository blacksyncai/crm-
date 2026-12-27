<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\RealEstate\Counties\CountyLand;
use Webkul\Workspace\RealEstate\Counties\EsriParcelLayer;
use Webkul\Workspace\RealEstate\Counties\ForfeitureList;
use Webkul\Workspace\RealEstate\Land;
use Webkul\Workspace\RealEstate\Pipelines;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\ProviderException;
use Webkul\Workspace\RealEstate\Wholesaling;

uses(DatabaseTransactions::class);

/** A made-up Lake-style parcel layer: two vacant parcels and a house. No real parcels or people. */
function fakeLayerRows(): array
{
    $square = fn ($x, $y) => ['rings' => [[[$x, $y], [$x + 0.01, $y], [$x + 0.01, $y + 0.01], [$x, $y + 0.01], [$x, $y]]]];

    return [
        ['attributes' => ['OBJECTID' => 1, 'PARCELID' => '99-001-001-00', 'PROPADDRESS' => null, 'PROPNUMBER' => null, 'PROPSTREET' => null, 'OWNERNAME' => 'PRAIRIE DANA',
            'OWNERADDRESS' => '1 FIXTURE WAY', 'OWNERCITY' => 'TUCSON', 'OWNERSTATE' => 'AZ', 'OWNERZIP' => '85701', 'PROPCLASS' => '402', 'ACREAGE' => 10.0,
            'STATEEQVALUE' => 5000, 'TAXVALUE' => 3000, 'PREPERCENTAGE' => 0, 'LEGALDESC' => 'TEST LOT 1', 'MUNICIPALITY' => null], 'geometry' => $square(-85.80, 43.90)],
        ['attributes' => ['OBJECTID' => 2, 'PARCELID' => '99-001-002-00', 'PROPADDRESS' => '12 SAMPLE RD', 'OWNERNAME' => 'HOMEOWNER PAT', 'OWNERADDRESS' => '12 SAMPLE RD',
            'OWNERCITY' => 'BALDWIN', 'OWNERSTATE' => 'MI', 'OWNERZIP' => '49304', 'PROPCLASS' => '401', 'ACREAGE' => 1.0, 'STATEEQVALUE' => 40000, 'PREPERCENTAGE' => 100], 'geometry' => $square(-85.82, 43.91)],
        ['attributes' => ['OBJECTID' => 3, 'PARCELID' => '99-001-003-00', 'PROPADDRESS' => null, 'OWNERNAME' => 'TEST TIMBER LLC', 'OWNERADDRESS' => 'PO BOX 1',
            'OWNERCITY' => 'BALDWIN', 'OWNERSTATE' => 'MI', 'OWNERZIP' => '49304', 'PROPCLASS' => '102', 'ACREAGE' => 40.0, 'STATEEQVALUE' => 30000, 'PREPERCENTAGE' => 0], 'geometry' => $square(-85.84, 43.92)],
    ];
}

/** Answers ArcGIS REST requests the way a FeatureServer layer does, from fakeLayerRows(). */
function fakeLayer(): void
{
    $fields = ['OBJECTID' => 'esriFieldTypeOID', 'PARCELID' => 'esriFieldTypeString', 'PROPADDRESS' => 'esriFieldTypeString', 'PROPNUMBER' => 'esriFieldTypeString',
        'PROPSTREET' => 'esriFieldTypeString', 'OWNERNAME' => 'esriFieldTypeString', 'OWNERADDRESS' => 'esriFieldTypeString', 'OWNERCITY' => 'esriFieldTypeString',
        'OWNERSTATE' => 'esriFieldTypeString', 'OWNERZIP' => 'esriFieldTypeString', 'PROPCLASS' => 'esriFieldTypeString', 'ACREAGE' => 'esriFieldTypeDouble',
        'STATEEQVALUE' => 'esriFieldTypeInteger', 'TAXVALUE' => 'esriFieldTypeInteger', 'PREPERCENTAGE' => 'esriFieldTypeInteger', 'LEGALDESC' => 'esriFieldTypeString', 'MUNICIPALITY' => 'esriFieldTypeString'];
    Http::fake(['services6.arcgis.com/*' => function ($request) use ($fields) {
        if (! str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/query')) {
            return Http::response(['name' => 'Parcels2026', 'maxRecordCount' => 2, 'geometryType' => 'esriGeometryPolygon',
                'fields' => array_map(fn ($n, $t) => ['name' => $n, 'type' => $t], array_keys($fields), $fields)]);
        }
        $q = $request->data();
        $rows = fakeLayerRows();
        foreach ([['PROPCLASS', '/PROPCLASS IN \(([^)]*)\)/'], ['PARCELID', '/PARCELID IN \(([^)]*)\)/']] as [$field, $pattern]) {
            if (preg_match($pattern, $q['where'], $m)) {
                $want = array_map(fn ($v) => trim($v, " '"), explode(',', $m[1]));
                $rows = array_values(array_filter($rows, fn ($r) => in_array((string) ($r['attributes'][$field] ?? ''), $want, true)));
            }
        }
        if (preg_match('/ACREAGE >= ([\d.]+)/', $q['where'], $m)) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['attributes']['ACREAGE'] >= (float) $m[1]));
        }
        if (str_contains($q['where'], "OWNERSTATE NOT IN ('MI'")) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['attributes']['OWNERSTATE'] !== 'MI'));
        }
        if (($q['returnCountOnly'] ?? '') === 'true') {
            return Http::response(['count' => count($rows)]);
        }
        $page = array_slice($rows, (int) ($q['resultOffset'] ?? 0), (int) ($q['resultRecordCount'] ?? 2));

        return Http::response(['features' => $page, 'exceededTransferLimit' => count($rows) > (int) ($q['resultOffset'] ?? 0) + count($page)]);
    }, 'geocoding.geo.census.gov/*' => function ($request) {
        preg_match_all('/^"(\d+)","([^"]*)"/m', $request->body(), $m, PREG_SET_ORDER);

        return Http::response(implode("\n", array_map(fn ($r) => str_starts_with($r[2], '7 Fixture') ? "\"{$r[1]}\",\"{$r[2]}\",\"Match\",\"Exact\",\"7 FIXTURE RD\",\"-85.5,43.5\",\"1\",\"L\"" : "\"{$r[1]}\",\"{$r[2]}\",\"No_Match\"", $m)));
    }]);
    Http::preventStrayRequests();
}

beforeEach(function () {
    config(['workspace.real_estate.enabled' => true]);
    app(Pipelines::class)->install('wholesaling');
    Wholesaling::forget();
    Wholesaling::setEnabled(true, null);
    auth()->guard('user')->setUser(getDefaultAdmin());
    Cache::flush();
    fakeLayer();
});

afterEach(fn () => Wholesaling::forget());

it('maps the column names Lake, Ottawa and the regional layer use, and turns rings into an outline and a center', function () {
    expect(EsriParcelLayer::mapFields(['PARCELID', 'OWNERNAME', 'OWNERADDRESS', 'OWNERSTATE', 'PROPCLASS', 'ACREAGE', 'STATEEQVALUE']))
        ->toMatchArray(['parcel' => 'PARCELID', 'owner' => 'OWNERNAME', 'mail_line' => 'OWNERADDRESS', 'mail_state' => 'OWNERSTATE', 'class' => 'PROPCLASS', 'acres' => 'ACREAGE', 'sev' => 'STATEEQVALUE'])
        ->and(EsriParcelLayer::mapFields(['FinalPIN', 'FinalPackedPIN', 'OwnerName', 'MailingAddress', 'MailingState', 'PropertyClass', 'Acreage', 'SEVValue']))
        ->toMatchArray(['parcel' => 'FinalPIN', 'packed' => 'FinalPackedPIN', 'mail_line' => 'MailingAddress', 'class' => 'PropertyClass', 'sev' => 'SEVValue'])
        ->and(EsriParcelLayer::mapFields(['parcelnum', 'ownername', 'ownerstree', 'ownerstate', 'propclass', 'totalacres', 'propaddrnu', 'propstreet']))
        ->toMatchArray(['parcel' => 'parcelnum', 'mail_line' => 'ownerstree', 'acres' => 'totalacres', 'house' => 'propaddrnu', 'street' => 'propstreet']);
    [$polygon, $center] = EsriParcelLayer::shape(['rings' => [[[0, 0], [2, 0], [2, 2], [0, 2], [0, 0]]]]);
    expect($polygon['type'])->toBe('Polygon')->and($center)->toBe([1.0, 1.0])
        ->and(EsriParcelLayer::format('9900100100', 'XX-XXX-XXX-XX'))->toBe('99-001-001-00')->and(EsriParcelLayer::format('99001', 'XX-XXX-XXX-XX'))->toBe('')
        ->and(EsriParcelLayer::validUrl(CountyLand::COUNTIES['lake']['layer']))->toBeTrue()
        ->and(EsriParcelLayer::validUrl('http://example.com/x'))->toBeFalse();
});

it('will not read a county layer whose terms need permission until someone confirms it', function () {
    expect(fn () => CountyLand::import('lake'))->toThrow(ProviderException::class, 'written permission');
    expect(DB::table('re_properties')->where('source', CountyLand::SOURCE)->where('county', 'Lake County')->count())->toBe(0);
    expect(fn () => CountyLand::import('mason', ['terms_ok' => true]))->toThrow(ProviderException::class, 'no class codes');
});

it('brings in a county’s vacant parcels with outline, map point, acres, value and owner markers', function () {
    $report = CountyLand::import('lake', ['terms_ok' => true]);
    expect($report['found'])->toBe(2)->and($report['created'])->toBe(2)->and($report['mapped'])->toBe(2)->and($report['out_of_state'])->toBe(1)
        ->and($report['by_use'])->toBe(['residential' => 1, 'agricultural' => 1]);

    $lot = DB::table('re_properties')->where('source', CountyLand::SOURCE)->where('apn', '99-001-001-00')->first();
    $facts = Land::facts($lot);
    expect($lot->property_type)->toBe('Land')->and($lot->county)->toBe('Lake County')->and($lot->fips)->toBe('26085')
        ->and($lot->address_line)->toBe('Parcel 99-001-001-00')->and($lot->city)->toBe('Lake County')
        ->and(round((float) $lot->lat, 3))->toBe(43.905)->and(json_decode($lot->boundary, true)['type'])->toBe('Polygon')
        ->and((int) $lot->est_value)->toBe(10000)->and($facts['acres'])->toEqual(10.0)->and($facts['use'])->toBe('residential')->and($facts['sev'])->toBe(5000)
        ->and($facts['out_of_state'])->toBeTrue()
        ->and(json_decode($lot->distress, true))->toHaveKey('out_of_state');
    expect(DB::table('re_properties')->where('apn', '99-001-002-00')->exists())->toBeFalse();

    // Filters narrow the query, and a second run refreshes instead of doubling.
    $again = CountyLand::import('lake', ['terms_ok' => true, 'min_acres' => 20]);
    expect($again['found'])->toBe(1)->and($again['refreshed'])->toBe(1)
        ->and(CountyLand::import('lake', ['terms_ok' => true, 'out_of_state' => true])['found'])->toBe(1)
        ->and(DB::table('re_properties')->where('source', CountyLand::SOURCE)->where('county', 'Lake County')->count())->toBe(2);
});

it('reads a printed two-column notice: parcel, owners, amount, estates and site addresses', function () {
    $text = <<<'TXT'
 NAME                             PARCEL ID      AMOUNT     NAME                            PARCEL ID       AMOUNT
FIXTURE LAND CO                  9900100100     $1,234.56   SAMPLE, ALEX                    9900100300   $410.00
PRAIRIE (ESTATE), DANA           9900100100     $1,234.56   SAMPLE, ROBIN                   9900100300   $410.00
NOBODY, CHRIS                    9900199900       $99.10    Call (231) 555-0100 or 231-555-0100 by 09-15-26
9900100100 E FIXTURE RD, BALDWIN                 9900100300 7 SAMPLE TRL, IDLEWILD
TXT;
    $rows = ForfeitureList::parse($text);
    expect(array_column($rows, 'parcel'))->toBe(['9900100100', '9900100300', '9900199900'])
        ->and($rows['9900100100']['owners'])->toBe(['FIXTURE LAND CO', 'PRAIRIE (ESTATE), DANA'])
        ->and($rows['9900100100']['amount'])->toBe(1234.56)->and($rows['9900100100']['decedent'])->toBe('PRAIRIE (ESTATE), DANA')
        ->and($rows['9900100100']['address'])->toBe('E FIXTURE RD')->and($rows['9900100100']['city'])->toBe('Baldwin')
        ->and($rows['9900100300']['owners'])->toBe(['SAMPLE, ALEX', 'SAMPLE, ROBIN'])->and($rows['9900100300']['city'])->toBe('Idlewild');

    $csv = ForfeitureList::fromCsv("Parcel Number,Owner Name,Total Due\n99-001-003-00,TEST TIMBER LLC,\"$2,000.00\"\n");
    expect($csv['9900100300']['amount'])->toBe(2000.0)->and($csv['9900100300']['owners'])->toBe(['TEST TIMBER LLC']);
});

it('joins a foreclosure list to the layer by parcel number and marks the matches delinquent', function () {
    $list = ForfeitureList::parse("PRAIRIE (ESTATE), DANA   9900100100   \$1,234.56\nHOMEOWNER, PAT   9900100200   \$800.00\nNOBODY, CHRIS   9900199900   \$99.10\n");
    $report = CountyLand::importList('lake', $list, ['terms_ok' => true, 'land_only' => true, 'list_name' => 'Lake 2027 show cause list', 'pay_by' => '2027-03-31']);
    expect($report['listed'])->toBe(3)->and($report['matched'])->toBe(2)->and($report['found'])->toBe(1)->and($report['skipped_built'])->toBe(1)
        ->and($report['unmatched'])->toBe(['9900199900']);

    $lot = DB::table('re_properties')->where('apn', '99-001-001-00')->first();
    $distress = json_decode($lot->distress, true);
    expect(Land::facts($lot)['delinquent'])->toMatchArray(['list' => 'Lake 2027 show cause list', 'amount' => 1234.56, 'pay_by' => '2027-03-31'])
        ->and($distress)->toHaveKeys(['tax_delinquent', 'inherited', 'out_of_state'])
        ->and(DB::table('re_property_events')->where('property_id', $lot->id)->where('kind', 'tax_forfeiture')->value('price'))->toEqual(1235);

    // Without land_only the house is brought in too, marked delinquent but not labeled land.
    CountyLand::importList('lake', $list, ['terms_ok' => true]);
    $house = DB::table('re_properties')->where('apn', '99-001-002-00')->first();
    expect($house->property_type)->not->toBe('Land')->and(json_decode($house->distress, true))->toHaveKey('tax_delinquent');
});

it('takes a parcel CSV for a county with no layer', function () {
    $csv = "Parcel ID,Owner Name,Mailing Address,Mailing City,Mailing State,Mailing Zip,Property Address,Property City,Property Zip,Acres,Property Class,SEV\n"
        ."88-010-001-00,PRAIRIE DANA,1 FIXTURE WAY,TUCSON,AZ,85701,7 Fixture Rd,Harrisville,48740,2.5,402,4000\n"
        ."88-010-002-00,HOMEOWNER PAT,9 SAMPLE RD,HARRISVILLE,MI,48740,9 Sample Rd,Harrisville,48740,1,401,50000\n";
    $report = CountyLand::importCsv('Fixture County', $csv, ['land_only' => true]);
    expect($report['found'])->toBe(1)->and($report['skipped_built'])->toBe(1)->and($report['mapped'])->toBe(1);
    $lot = DB::table('re_properties')->where('apn', '88-010-001-00')->first();
    expect($lot->property_type)->toBe('Land')->and($lot->county)->toBe('Fixture County')->and($lot->address_line)->toBe('7 Fixture Rd')
        ->and((float) $lot->lat)->toBe(43.5)->and(Land::facts($lot)['acres'])->toEqual(2.5);
});

it('runs the county importers from the Land tab and records who confirmed the terms', function () {
    $this->get(route('admin.workspace.real_estate.land'))->assertOk()->assertSee('Michigan counties')->assertSee('Written permission needed')->assertSee('Open license');

    $this->post(route('admin.workspace.real_estate.land.county'), ['county' => 'lake'])->assertSessionHas('error');
    $this->post(route('admin.workspace.real_estate.land.county'), ['county' => 'lake', 'terms_ok' => 1, 'limit' => 50])
        ->assertRedirect(route('admin.workspace.real_estate.land'))->assertSessionHas('success');
    $log = json_decode(DB::table('workspace_records')->where('kind', 're_land_import')->latest('id')->value('data'), true);
    expect($log['found'])->toBe(2)->and($log['terms'])->toBe('permission')->and($log['terms_confirmed_by'])->toBe(getDefaultAdmin()->id);

    $file = UploadedFile::fake()->createWithContent('list.txt', "PRAIRIE, DANA   9900100100   \$50.00\n");
    $this->post(route('admin.workspace.real_estate.land.county_list'), ['county' => 'lake', 'terms_ok' => 1, 'land_only' => 1, 'file' => $file])
        ->assertSessionHas('success', fn ($m) => str_contains($m, '1 parcels on the list, 1 found'));

    $csv = UploadedFile::fake()->createWithContent('parcels.csv', "Parcel ID,Owner Name,Acres,Property Class\n77-001-001-00,SAMPLE ROBIN,3,402\n");
    $this->post(route('admin.workspace.real_estate.land.upload'), ['county_name' => 'Fixture', 'file' => $csv, 'land_only' => 1])->assertSessionHas('success');
    expect(DB::table('re_properties')->where('apn', '77-001-001-00')->value('property_type'))->toBe('Land');
});

it('keeps parcels apart when they share a site address or have no house number', function () {
    $store = app(PropertyStore::class);
    $row = fn ($id, $address, $apn = null) => ['provider_id' => $id, 'address_line' => $address, 'city' => 'Fixtureville', 'state' => 'MI', 'zip' => '49304', 'apn' => $apn];
    $a = $store->upsert('test_src', $row('a', 'SAMPLE RD', '99-1'));
    $b = $store->upsert('test_src', $row('b', 'SAMPLE RD', '99-2'));
    $c = $store->upsert('test_src', $row('c', '12 Sample Rd', '99-3'));
    $d = $store->upsert('test_src', $row('d', '12 Sample Rd', '99-4'));
    $e = $store->upsert('other_src', $row('e', '12 SAMPLE RD'));
    expect(count(array_unique([$a, $b, $c, $d])))->toBe(4)->and($e)->toBe($c);
});
