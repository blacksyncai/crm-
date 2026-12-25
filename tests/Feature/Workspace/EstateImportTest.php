<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\RealEstate\Estates\EstateFile;
use Webkul\Workspace\RealEstate\Estates\EstateListImporter;
use Webkul\Workspace\RealEstate\Estates\WholesaleCommand;
use Webkul\Workspace\RealEstate\Pipelines;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\WayneCountyAssessor;
use Webkul\Workspace\RealEstate\Wholesaling;

uses(DatabaseTransactions::class);

/** A one-city assessment roll on disk with the columns the county publishes, and a two-row estate list. */
function estateFixtures(): array
{
    $dir = sys_get_temp_dir().'/wayne-'.uniqid();
    mkdir($dir);
    $head = ['Parcels.pnum', 'ParcelMaster.totalacres', 'Parcels.propclass', 'Parcels.propstatus', 'ParcelMaster.lastSalePrice', 'ParcelMaster.lastSaleDate', 'ParcelReadonly.AdjPRE_0_3',
        'ParcelMaster.esttcv', 'ParcelMaster.resb_floorarea', 'ParcelMaster.resb_yearbuilt', 'ParcelReadonly.ass_1', 'ParcelReadonly.tax_1', 'ParcelReadonly.mborsev_1',
        'ParcelMaster.ownername1', 'ParcelMaster.ownername2', 'ParcelMaster.ownercity', 'ParcelMaster.ownerstate', 'ParcelMaster.ownerstreetaddr', 'ParcelMaster.ownerzip',
        'ParcelMaster.propstreetcombined', 'ParcelMaster.propzip', 'ParcelMaster.resb_style', 'ParcelMaster.resb_basementarea', 'ParcelMaster.resb_fullbaths', 'ParcelMaster.resb_halfbaths',
        'ParcelMaster.resb_nbed', 'ParcelMaster.resb_depr', 'ParcelReadonly.legalDescription'];
    $rows = [
        ['99 023 03 0356 002', '0.114', '401', 'Active', '0', '', '100', '135284', '695', '1938', '70900', '60818', '70900', 'MARLOW, ARIEL', '', 'ALLEN PARK', 'MI', '6625 FIXTUREWOOD', '48101', '6625 FIXTUREWOOD', '48101', 'ONE STORY', '682', '1', '0', '0', '59', 'LOT 356'],
        ['99 014 02 0076 000', '0.091', '401', 'Active', '0', '', '100', '91214', '1152', '1927', '45600', '30000', '45600', 'ESTATE OF SUSAN AKERS', '', 'ALLEN PARK', 'MI', '15582 FIXTUREMOOR', '48101', '15582 FIXTUREMOOR', '48101', 'TWO STORY', '0', '1', '1', '3', '50', 'LOT 76'],
    ];
    $fh = fopen($dir.'/allen-park-city.csv', 'w');
    fputcsv($fh, $head);
    foreach ($rows as $row) {
        fputcsv($fh, $row);
    }
    fclose($fh);
    $list = $dir.'/list.csv';
    file_put_contents($list, "address,city,parcel_id,decedent,estate_contact_or_heir,free_and_clear,liens_named,score,notes\n"
        ."6625 Fixturewood,Allen Park,99023030356002,Kip Douglas Flood,Melanie Flood,yes,0,11,no mortgage holder listed; estate contact named\n"
        ."15582 Fixturemoor,Allen Park,99014020076000,Susan Akers,,yes,0,10,no mortgage holder listed\n");

    return [$dir, $list];
}

beforeEach(function () {
    config(['workspace.real_estate.enabled' => true]);
    app(Pipelines::class)->install('wholesaling');
    auth()->guard('user')->setUser(getDefaultAdmin());
});

it('imports an estate list as wholesaling leads filled from the county roll, and adds nothing on a second run', function () {
    [$dir, $list] = estateFixtures();
    $importer = new EstateListImporter(app(PropertyStore::class), new WayneCountyAssessor($dir));

    $preview = $importer->run($list, false, getDefaultAdmin());
    expect($preview['created'])->toBe(2)->and(DB::table('re_properties')->where('source', 'wayne_forfeit')->whereIn('provider_id', ['parcel:99023030356002', 'parcel:99014020076000'])->count())->toBe(0);

    $report = $importer->run($list, true, getDefaultAdmin());
    expect($report['created'])->toBe(2)->and($report['enriched'])->toBe(2);

    $p = DB::table('re_properties')->where('source', 'wayne_forfeit')->where('provider_id', 'parcel:99023030356002')->first();
    expect($p->sqft)->toBe(695)->and($p->year_built)->toBe(1938)->and((int) $p->est_value)->toBe(135284)->and($p->last_sale_price)->toBeNull()
        ->and($p->beds)->toBeNull()->and(json_decode($p->owner_names, true))->toBe(['MARLOW, ARIEL'])->and($p->organization_id)->not->toBeNull();
    expect(json_decode($p->distress, true))->toMatchArray(['tax_delinquent' => true, 'probate' => true]);
    expect(json_decode($p->fields, true)['sqft']['source'])->toBe('wayne_assessor');

    $deal = DB::table('leads')->find($p->opportunity_id);
    expect($deal->lead_pipeline_id)->toBe(DB::table('lead_pipelines')->where('name', 'Wholesaling')->value('id'));
    expect(DB::table('lead_tags')->join('tags', 'tags.id', '=', 'lead_tags.tag_id')->where('lead_id', $deal->id)->pluck('tags.name')->sort()->values()->all())->toBe(['estate', 'tax-forfeit-2027']);
    expect(DB::table('workspace_lead_labels')->where('organization_id', $p->organization_id)->pluck('label')->sort()->values()->all())->toBe(['estate', 'tax-forfeit-2027']);
    expect(DB::table('persons')->where('organization_id', $p->organization_id)->value('name'))->toBe('Melanie Flood');
    $other = DB::table('re_properties')->where('source', 'wayne_forfeit')->where('provider_id', 'parcel:99014020076000')->first();
    expect(DB::table('persons')->where('organization_id', $other->organization_id)->value('name'))->toBe('Estate of Susan Akers')->and((float) $other->baths)->toBe(1.5);

    $again = $importer->run($list, true, getDefaultAdmin());
    expect($again['created'])->toBe(0)->and($again['existing'])->toBe(2)
        ->and(DB::table('organizations')->where('name', '6625 Fixturewood, Allen Park, MI')->count())->toBe(1);
});

it('shows the property workspace on the lead page with sources, the deadline and the heir script, leaving unknowns empty', function () {
    [$dir, $list] = estateFixtures();
    (new EstateListImporter(app(PropertyStore::class), new WayneCountyAssessor($dir)))->run($list, true, getDefaultAdmin());
    $p = DB::table('re_properties')->where('source', 'wayne_forfeit')->where('provider_id', 'parcel:99023030356002')->first();

    Carbon::setTestNow('2027-03-01 12:00:00');
    $file = EstateFile::forOrganization($p->organization_id);
    expect($file['deadline']['days'])->toBe(30)->and($file['owner_differs'])->toBeTrue()
        ->and(collect($file['money'])->firstWhere('label', 'Back taxes to redeem')['value'])->toBeNull();

    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.leads.view', $p->organization_id))->assertOk()
        ->assertSee('Property workspace')->assertSee('days to redeem')->assertSee('Check title: owner of record differs')
        ->assertSee('695 sq ft')->assertSee('Wayne County 2026 assessment roll')->assertSee('Melanie')->assertSee('Look up the deed');
    Carbon::setTestNow();
});

it('matches county rows by parcel in any format, and by address only when one parcel has it', function () {
    expect(WayneCountyAssessor::addressKey('11961 Amherst Ct'))->toBe('11961 AMHERST')
        ->and(WayneCountyAssessor::slug('Garden City'))->toBe('garden-city')
        ->and(WayneCountyAssessor::slug('Redford Township'))->toBe('redford-township')
        ->and(WayneCountyAssessor::slug('Allen Park'))->toBe('allen-park-city');
    [$dir] = estateFixtures();
    $a = new WayneCountyAssessor($dir);
    expect($a->find('Allen Park', '99-023-03-0356-002', 'nowhere')['apn'])->toBe('99 023 03 0356 002')
        ->and($a->find('Allen Park', null, '15582 Fixturemoor St')['sqft'])->toBe(1152)
        ->and($a->find('Allen Park', null, '1 Nowhere'))->toBeNull();
});

it('ranks wholesale leads for calling with reasons and shows the command center', function () {
    [$dir, $list] = estateFixtures();
    (new EstateListImporter(app(PropertyStore::class), new WayneCountyAssessor($dir)))->run($list, true, getDefaultAdmin());
    Carbon::setTestNow('2027-03-10 09:00:00');

    $c = WholesaleCommand::summary();
    $mine = $c['ranked']->filter(fn ($d) => str_contains((string) $d->address_line, 'Fixture'))->values();
    expect($mine)->toHaveCount(2)->and($mine[0]->address_line)->toBe('6625 Fixturewood')
        ->and(collect($mine[0]->reasons)->pluck('why'))->toContain('Heir named', 'No mortgage listed', 'Not contacted yet', '21 days to deadline', 'Check title')
        ->and($c['deadline_days'])->toBeLessThanOrEqual(21);

    Wholesaling::forget();
    Wholesaling::setEnabled(true, getDefaultAdmin()->id);
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.real_estate.wholesale'))->assertOk()
        ->assertSee('Call these first')->assertSee('Next redemption deadline')->assertSee('Check title first');
    Wholesaling::forget();
    Carbon::setTestNow();
});
