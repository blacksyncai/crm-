<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\User\Models\User;
use Webkul\Workspace\Ai\Agent;
use Webkul\Workspace\RealEstate\Pipelines;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Wholesaling;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['workspace.real_estate.enabled' => true]);
    Wholesaling::forget();
});

afterEach(fn () => Wholesaling::forget());

function wsAdmin()
{
    return test()->actingAs(getDefaultAdmin(), 'user');
}

function wsProperty(array $overrides = []): int
{
    return app(PropertyStore::class)->upsert('csv', array_merge([
        'provider_id' => uniqid('ws'), 'address_line' => '7 Fixture Ln', 'city' => 'Testville', 'state' => 'MI', 'zip' => '48201',
        'lat' => 42.33, 'lng' => -83.05, 'property_type' => 'Single Family', 'beds' => 3, 'baths' => 1, 'sqft' => 1200,
    ], $overrides));
}

/** A deal in the Wholesaling pipeline at the given stage, linked to a property. */
function wsDeal(string $stage, ?int $propertyId = null, array $terms = []): int
{
    $pipeline = app(Pipelines::class)->install('wholesaling');
    $stageId = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline->id)->where('name', $stage)->value('id');
    $deal = DB::table('leads')->insertGetId(['title' => 'WSTEST '.uniqid(), 'lead_value' => 0, 'status' => 1, 'user_id' => getDefaultAdmin()->id,
        'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stageId, 'created_at' => now(), 'updated_at' => now()]);
    if ($propertyId) {
        DB::table('re_properties')->where('id', $propertyId)->update(['opportunity_id' => $deal]);
    }
    if ($terms) {
        DB::table('re_deal_terms')->insert($terms + ['opportunity_id' => $deal, 'created_at' => now(), 'updated_at' => now()]);
    }

    return $deal;
}

function wsBuyer(array $overrides = []): int
{
    return DB::table('re_buyers')->insertGetId(array_merge(['name' => 'Fixture Buyer', 'email' => uniqid('buyer').'@example.test', 'zips' => json_encode(['48201']), 'states' => json_encode(['MI']),
        'property_types' => json_encode(['Single Family']), 'price_min' => 50000, 'price_max' => 150000, 'funding' => 'cash', 'created_at' => now(), 'updated_at' => now()], $overrides));
}

it('shows wholesaling only in real estate workspaces, with a switch that wins', function () {
    wsAdmin();
    DB::table('workspace_records')->whereIn('kind', ['onboarding', 're_wholesaling'])->delete();
    expect(Wholesaling::enabled())->toBeFalse();
    // A link to a wholesale page while the tools are off explains them and offers the switch, never a dead end.
    test()->get(route('admin.workspace.real_estate.wholesale'))->assertOk()->assertSee('Wholesaling tools are off')->assertSee('Turn on wholesaling');
    test()->get(route('admin.workspace.real_estate.buyers'))->assertOk()->assertSee('Turn on wholesaling');
    test()->postJson(route('admin.workspace.real_estate.buyers.store'), ['name' => 'X'])->assertNotFound();
    test()->get(route('admin.workspace.real_estate.index'))->assertOk()->assertDontSee('Cash buyers')->assertDontSee('Most motivated');
    test()->post(route('admin.workspace.real_estate.pipelines.install', 'wholesaling'))->assertNotFound();

    DB::table('workspace_records')->insert(['kind' => 'onboarding', 'title' => 'Fixture Realty', 'status' => 'complete', 'data' => json_encode(['industry' => 'real-estate']), 'created_at' => now(), 'updated_at' => now()]);
    Wholesaling::forget();
    expect(Wholesaling::enabled())->toBeTrue();
    test()->get(route('admin.workspace.real_estate.index'))->assertOk()->assertSee('Cash buyers')->assertSee('Most motivated');
    test()->get(route('admin.workspace.real_estate.wholesale'))->assertOk()->assertSee(Wholesaling::pipeline() ? 'Wholesale deals' : 'Set up the wholesaling pipeline');

    test()->post(route('admin.workspace.real_estate.wholesale.switch'), ['on' => 0])->assertRedirect();
    Wholesaling::forget();
    expect(Wholesaling::enabled())->toBeFalse();
    test()->post(route('admin.workspace.real_estate.wholesale.switch'), ['on' => 1])->assertRedirect();
    Wholesaling::forget();
    expect(Wholesaling::enabled())->toBeTrue();
});

it('scores seller motivation from distress markers and list stacking, and sorts by it', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    $a = wsProperty(['address_line' => '1 Motivated St']);
    $b = wsProperty(['address_line' => '2 Calm St']);

    test()->postJson(route('admin.workspace.real_estate.distress'), ['ids' => [$a], 'marker' => 'pre_foreclosure', 'on' => true])->assertOk()->assertJson(['changed' => 1]);
    test()->postJson(route('admin.workspace.real_estate.distress'), ['ids' => [$a], 'marker' => 'vacant', 'on' => true])->assertOk();
    test()->postJson(route('admin.workspace.real_estate.distress'), ['ids' => [$a], 'marker' => 'not_a_marker', 'on' => true])->assertUnprocessable();
    expect((int) DB::table('re_properties')->where('id', $a)->value('motivation'))->toBe(40);

    foreach (range(1, 3) as $n) {
        test()->postJson(route('admin.workspace.real_estate.lists.store'), ['name' => "Stack {$n}", 'ids' => [$a, $b]])->assertOk();
    }
    $pa = DB::table('re_properties')->find($a);
    expect((int) $pa->list_count)->toBe(3)->and((int) $pa->motivation)->toBe(55)
        ->and((int) DB::table('re_properties')->where('id', $b)->value('motivation'))->toBe(15);

    $profile = test()->getJson(route('admin.workspace.real_estate.show', $a))->assertOk()->json('motivation');
    expect($profile['score'])->toBe(55)->and($profile['stacked'])->toBeTrue()->and($profile['markers'])->toEqual(['pre_foreclosure', 'vacant']);

    $rows = test()->getJson(route('admin.workspace.real_estate.rows', ['sort' => 'motivation']))->assertOk()->json('rows');
    $ids = array_column($rows, 'id');
    expect(array_search($a, $ids))->toBeLessThan(array_search($b, $ids));

    $list = DB::table('re_lists')->where('name', 'Stack 1')->value('id');
    test()->deleteJson(route('admin.workspace.real_estate.lists.delete', $list))->assertOk();
    expect((int) DB::table('re_properties')->where('id', $a)->value('motivation'))->toBe(45);

    test()->postJson(route('admin.workspace.real_estate.distress'), ['ids' => [$a], 'marker' => 'vacant', 'on' => false])->assertOk();
    expect((int) DB::table('re_properties')->where('id', $a)->value('motivation'))->toBe(30);
});

it('matches cash buyers to deals in Dispositions with the zip, type, price and state rubric', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    $property = wsProperty();
    $deal = wsDeal('Dispositions', $property, ['contract_price' => 80000, 'assignment_fee' => 12000]);
    DB::table('re_buyers')->delete(); // rolled back after the test
    $best = wsBuyer(['name' => 'Best Fit Capital']);
    $stateOnly = wsBuyer(['name' => 'State Only LLC', 'zips' => json_encode(['90210']), 'property_types' => json_encode(['Condo']), 'price_min' => null, 'price_max' => null]);
    $tooCheap = wsBuyer(['name' => 'Bargain Hunter', 'price_max' => 40000]);
    wsBuyer(['name' => 'Inactive Ivan', 'active' => false]);

    $row = Wholesaling::deals()->firstWhere('id', $deal);
    expect($row->price)->toBe(92000);
    $matches = Wholesaling::matches($row);
    expect($matches->pluck('buyer.name')->all())->toBe(['Best Fit Capital', 'State Only LLC'])
        ->and($matches[0]['score'])->toBe(90)->and($matches[1]['score'])->toBe(15);

    test()->get(route('admin.workspace.real_estate.wholesale'))->assertOk()->assertSee('Best Fit Capital')->assertSee('State Only LLC')
        ->assertDontSee('Bargain Hunter')->assertDontSee('Inactive Ivan')->assertSee('$12,000')->assertSee('InsulaCRM');

    // Deal blast: drafts only, one per buyer with an email, marked on the deal.
    $sent = DB::table('emails')->count();
    test()->post(route('admin.workspace.real_estate.wholesale.blast', $deal), ['buyer_ids' => [$best, $stateOnly]])->assertRedirect()->assertSessionHas('success');
    $drafts = DB::table('workspace_records')->where('kind', 'jarvis_draft')->where('status', 'pending')->where('title', 'like', 'Off-market deal: 7 Fixture Ln%')->get();
    expect($drafts)->toHaveCount(2)->and(DB::table('emails')->count())->toBe($sent)
        ->and(json_decode($drafts[0]->data, true)['body'])->toContain('Price: $92,000')
        ->and(DB::table('re_deal_buyers')->where('opportunity_id', $deal)->pluck('status')->unique()->all())->toBe(['drafted']);

    // Backing out costs reliability; an assignment records the buyer.
    test()->post(route('admin.workspace.real_estate.wholesale.buyer_status', [$deal, $stateOnly]), ['status' => 'backed_out'])->assertRedirect();
    test()->post(route('admin.workspace.real_estate.wholesale.buyer_status', [$deal, $best]), ['status' => 'assigned'])->assertRedirect();
    expect((int) DB::table('re_buyers')->where('id', $stateOnly)->value('reliability'))->toBe(80)
        ->and((int) DB::table('re_buyers')->where('id', $best)->value('closed_count'))->toBe(1)
        ->and((int) DB::table('re_deal_terms')->where('opportunity_id', $deal)->value('buyer_id'))->toBe($best);
    expect(DB::table('re_buyers')->where('id', $tooCheap)->exists())->toBeTrue();
});

it('keeps contract terms and starts a 48-hour due-diligence clock at Under contract', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    $deal = wsDeal('Offer made', wsProperty());
    $pipeline = Wholesaling::pipeline();
    $under = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline->id)->where('name', 'Under contract')->value('id');

    Carbon::setTestNow('2026-12-23 10:00:00');
    test()->putJson(route('admin.workspace.opportunities.stage', $deal), ['lead_pipeline_stage_id' => $under])->assertOk();
    $terms = DB::table('re_deal_terms')->where('opportunity_id', $deal)->first();
    expect($terms)->not->toBeNull()->and(Carbon::parse($terms->contract_signed_at)->toDateTimeString())->toBe('2026-12-23 10:00:00');

    Carbon::setTestNow('2026-12-24 00:30:00');
    $clock = Wholesaling::countdown($terms->contract_signed_at, 48);
    expect($clock['hours_left'])->toBe(33)->and($clock['urgent'])->toBeFalse();
    Carbon::setTestNow('2026-12-25 03:00:00');
    expect(Wholesaling::countdown($terms->contract_signed_at, 48)['urgent'])->toBeTrue();
    Carbon::setTestNow('2026-12-25 12:00:00');
    expect(Wholesaling::countdown($terms->contract_signed_at, 48)['label'])->toBe('Due diligence ended 2h ago');

    test()->post(route('admin.workspace.real_estate.wholesale.terms', $deal), ['contract_price' => 70000, 'assignment_fee' => 9500, 'contract_signed_at' => '2026-12-25 09:00', 'due_diligence_hours' => 72, 'title_company' => 'Fixture Title'])->assertRedirect();
    $terms = DB::table('re_deal_terms')->where('opportunity_id', $deal)->first();
    expect((int) $terms->assignment_fee)->toBe(9500)->and((int) $terms->due_diligence_hours)->toBe(72)->and($terms->title_company)->toBe('Fixture Title');
    test()->get(route('admin.workspace.real_estate.wholesale'))->assertOk()->assertSee('69h left in due diligence')->assertSee('$9,500');
    Carbon::setTestNow();

    // Another pipeline's deal is untouched, and a non-wholesale deal is refused here.
    $other = DB::table('leads')->insertGetId(['title' => 'WSTEST other', 'lead_value' => 0, 'status' => 1, 'user_id' => getDefaultAdmin()->id, 'lead_pipeline_id' => 1, 'lead_pipeline_stage_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    test()->post(route('admin.workspace.real_estate.wholesale.terms', $other), ['assignment_fee' => 1])->assertNotFound();
});

it('manages cash buyers with buy boxes', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    test()->post(route('admin.workspace.real_estate.buyers.store'), ['name' => 'Lakeside Homes LLC', 'email' => 'lake@example.test', 'zips' => '48201, 48202 bad 4820', 'states' => 'mi, Ohio',
        'property_types' => ['Single Family', 'Multi-Family'], 'price_min' => 40000, 'price_max' => 120000, 'funding' => 'hard_money'])->assertRedirect()->assertSessionHas('success');
    $b = DB::table('re_buyers')->where('name', 'Lakeside Homes LLC')->first();
    expect(json_decode($b->zips, true))->toBe(['48201', '48202'])->and(json_decode($b->states, true))->toBe(['MI'])->and($b->funding)->toBe('hard_money')->and((int) $b->reliability)->toBe(100);

    test()->post(route('admin.workspace.real_estate.buyers.store'), ['name' => 'Bad range', 'price_min' => 100, 'price_max' => 50, 'funding' => 'cash'])->assertSessionHasErrors('price_max');
    test()->put(route('admin.workspace.real_estate.buyers.update', $b->id), ['name' => 'Lakeside Homes', 'funding' => 'cash', 'active' => 0])->assertRedirect();
    expect((bool) DB::table('re_buyers')->where('id', $b->id)->value('active'))->toBeFalse();
    test()->get(route('admin.workspace.real_estate.buyers'))->assertOk()->assertSee('Lakeside Homes')->assertSee('Inactive');
});

it('rotates new seller leads between the chosen teammates', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    $admin = getDefaultAdmin();
    $mate = User::create(['name' => 'Rotation Mate', 'email' => uniqid('rot').'@example.test', 'password' => bcrypt('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $admin->role_id]);
    expect(Wholesaling::nextOwner())->toBeNull();
    test()->post(route('admin.workspace.real_estate.wholesale.rotation'), ['user_ids' => [$admin->id, $mate->id]])->assertRedirect();
    expect([Wholesaling::nextOwner(), Wholesaling::nextOwner(), Wholesaling::nextOwner()])->toBe([$admin->id, $mate->id, $admin->id]);

    $property = wsProperty(['address_line' => '9 Rotation Way']);
    test()->postJson(route('admin.workspace.real_estate.save', $property), ['contact' => ['name' => 'Fixture Seller'], 'deal' => true])->assertOk();
    $p = DB::table('re_properties')->find($property);
    expect((int) $p->user_id)->toBe($mate->id)
        ->and((int) DB::table('organizations')->where('id', $p->organization_id)->value('user_id'))->toBe($mate->id)
        ->and((int) DB::table('persons')->where('id', $p->person_id)->value('user_id'))->toBe($mate->id)
        ->and((int) DB::table('leads')->where('id', $p->opportunity_id)->value('user_id'))->toBe($mate->id);

    test()->post(route('admin.workspace.real_estate.wholesale.rotation'), ['user_ids' => []])->assertRedirect();
    expect(Wholesaling::nextOwner())->toBeNull();
});

it('saves Field Scout finds to the map list with their markers', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    Http::fake(['geocoding.geo.census.gov/*' => Http::response(['result' => ['addressMatches' => []]])]);
    test()->post(route('admin.workspace.real_estate.scout.store'), ['address' => '55 Scout Fixture Rd, Testville, MI 48201', 'markers' => ['vacant', 'code_violation'], 'notes' => 'Boarded windows'])
        ->assertRedirect()->assertSessionHas('success');
    $p = DB::table('re_properties')->where('address_line', '55 Scout Fixture Rd')->first();
    expect($p)->not->toBeNull()->and($p->state)->toBe('MI')->and($p->zip)->toBe('48201')->and((int) $p->motivation)->toBe(25)
        ->and(DB::table('re_list_members as m')->join('re_lists as l', 'l.id', '=', 'm.list_id')->where('l.name', 'Field Scout')->where('m.property_id', $p->id)->exists())->toBeTrue();
    test()->get(route('admin.workspace.real_estate.scout'))->assertOk()->assertSee('55 Scout Fixture Rd')->assertSee('Boarded windows')->assertSee('not on the map yet');
    test()->post(route('admin.workspace.real_estate.scout.store'), ['address' => '1', 'markers' => ['nope']])->assertSessionHasErrors(['address', 'markers.0']);
});

it('knows the calling window in each contact time zone', function () {
    $now = Carbon::parse('2026-12-23 13:30:00', 'UTC');
    expect(Wholesaling::callWindow('MI', $now))->toMatchArray(['zone' => 'America/New_York', 'local' => '8:30 AM', 'open' => true])
        ->and(Wholesaling::callWindow('CA', $now))->toMatchArray(['local' => '5:30 AM', 'open' => false])
        ->and(Wholesaling::callWindow('az', Carbon::parse('2026-12-24 04:30:00', 'UTC'))['open'])->toBeFalse()
        ->and(Wholesaling::callWindow('ZZ', $now))->toBeNull();
});

it('finds investor buyers from recent purchase records and adds them in one click', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    config(['workspace.real_estate.keys.rentcast' => 'test-key']);
    DB::table('re_buyers')->delete();
    DB::table('workspace_records')->where('external_key', 're_buyer_scan:48205')->delete();
    $sale = fn ($addr, $owner, $type, $date, $price, $mail, $occupied = false) => ['addressLine1' => $addr, 'zipCode' => '48205', 'state' => 'MI', 'propertyType' => 'Single Family',
        'lastSaleDate' => $date.'T00:00:00.000Z', 'lastSalePrice' => $price, 'ownerOccupied' => $occupied,
        'owner' => ['names' => [$owner], 'type' => $type, 'mailingAddress' => ['formattedAddress' => $mail, 'addressLine1' => explode(',', $mail)[0], 'state' => 'MI']]];
    $recent = fn ($days) => now()->subDays($days)->toDateString();
    Http::fake(['api.rentcast.io/*' => Http::response([
        $sale('1 A St', 'FIXTURE HOMES LLC', 'Organization', $recent(20), 60000, '500 Office Rd, Detroit, MI'),
        $sale('2 B St', 'Fixture Homes L.L.C.', 'Organization', $recent(100), 80000, '500 Office Rd, Detroit, MI'),
        $sale('3 C St', 'FIXTURE HOMES 2 LLC', 'Organization', $recent(200), 70000, '500 Office Rd, Detroit, MI'),
        $sale('4 D St', 'Jane Fixture', 'Individual', $recent(50), 90000, '9 Elsewhere Ave, Troy, MI'),
        $sale('5 E St', 'Live Here', 'Individual', $recent(30), 95000, '5 E St, Detroit, MI', true),
        $sale('6 F St', 'OLD BUYER LLC', 'Organization', $recent(500), 40000, '1 Old Rd, Detroit, MI'),
    ])]);

    test()->get(route('admin.workspace.real_estate.buyers.find', ['zip' => '48205']))->assertOk()->assertSee('Scan 48205');
    Http::assertNothingSent();
    test()->post(route('admin.workspace.real_estate.buyers.scan'), ['zip' => '48205'])->assertRedirect()->assertSessionHas('success', '2 investor buyers found in 6 recent sales in 48205.');
    test()->post(route('admin.workspace.real_estate.buyers.scan'), ['zip' => '48205'])->assertRedirect();
    Http::assertSentCount(1);

    $scan = json_decode(DB::table('workspace_records')->where('external_key', 're_buyer_scan:48205')->value('data'), true);
    $top = $scan['buyers'][0];
    expect($top['name'])->toBe('Fixture Homes LLC')->and($top['purchases_12m'])->toBe(3)->and($top['purchases_3m'])->toBe(1)->and($top['tier'])->toBe('hot')
        ->and($top['price_min'])->toBe(60000)->and($top['price_max'])->toBe(80000)->and(count($top['aliases']))->toBe(2)
        ->and($scan['buyers'][1]['name'])->toBe('Jane Fixture')->and($scan['buyers'][1]['tier'])->toBe('cold');

    test()->get(route('admin.workspace.real_estate.buyers.find', ['zip' => '48205']))->assertOk()->assertSee('Fixture Homes LLC')->assertSee('Hot');
    test()->post(route('admin.workspace.real_estate.buyers.save_found'), ['zip' => '48205', 'keys' => [$top['key']]])->assertRedirect()->assertSessionHas('success', '1 buyer added to your cash buyer list.');
    $b = DB::table('re_buyers')->where('name', 'Fixture Homes LLC')->first();
    expect(json_decode($b->zips, true))->toBe(['48205'])->and((int) $b->price_min)->toBe(50000)->and((int) $b->price_max)->toBe(95000)->and($b->notes)->toContain('3 buys in 12 months');
    test()->post(route('admin.workspace.real_estate.buyers.save_found'), ['zip' => '48205', 'keys' => [$top['key']]])->assertSessionHas('success', '0 buyers added to your cash buyer list.');
});

it('imports a buyer list from CSV and skips duplicates', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    DB::table('re_buyers')->delete();
    $csv = "\xEF\xBB\xBFFirst Name,Last Name,Email,Phone,Zip Codes,Max Price\nAl,Investor,al@example.test,555-0100,\"48205, 48206\",\"\$150,000\"\nAl,Investor,al@example.test,,,\n,,,,,\n";
    $file = UploadedFile::fake()->createWithContent('buyers.csv', $csv);
    test()->post(route('admin.workspace.real_estate.buyers.import'), ['file' => $file])->assertRedirect()->assertSessionHas('success', 'Imported 1 buyer, skipped 2 (already on the list or no name).');
    $b = DB::table('re_buyers')->first();
    expect($b->name)->toBe('Al Investor')->and($b->email)->toBe('al@example.test')->and(json_decode($b->zips, true))->toBe(['48205', '48206'])->and((int) $b->price_max)->toBe(150000);
});

it('puts motivated sellers in the daily brief', function () {
    wsAdmin();
    Wholesaling::setEnabled(true, null);
    $id = wsProperty(['address_line' => '77 Brief Fixture St']);
    DB::table('re_properties')->where('id', $id)->update(['motivation' => 60, 'list_count' => 3, 'user_id' => getDefaultAdmin()->id]);
    $brief = app(Agent::class)->briefing(getDefaultAdmin(), null);
    $section = collect($brief['sections'])->firstWhere('key', 'motivated');
    expect($section)->not->toBeNull()->and(collect($section['items'])->pluck('title')->implode('|'))->toContain('77 Brief Fixture St');
});
