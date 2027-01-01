<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\RealEstate\Swarm;
use Webkul\Workspace\RealEstate\Wholesaling;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['workspace.real_estate.enabled' => true]);
    Wholesaling::forget();
    Wholesaling::setEnabled(true, null);
});

afterEach(fn () => Wholesaling::forget());

/** Fictional Realtor.com-shaped rows in a made-up town: no real homes or people. */
function swarmRow(array $overrides = []): array
{
    return array_merge([
        'property_id' => uniqid('sw'), 'status' => 'OFF_MARKET', 'mls_status' => 'Expired', 'style' => 'SINGLE_FAMILY', 'full_street_line' => '7 Swarm Ln', 'unit' => null,
        'city' => 'Testville', 'state' => 'IN', 'zip_code' => '46999', 'latitude' => 39.71, 'longitude' => -86.11, 'beds' => 3, 'full_baths' => 1, 'half_baths' => 0,
        'sqft' => 1000, 'year_built' => 1955, 'list_price' => 90000, 'estimated_value' => 200000, 'days_on_mls' => 120,
        'primary_photo' => 'https://ap.rdcpix.com/fixture-1.jpg', 'alt_photos' => 'https://ap.rdcpix.com/fixture-1.jpg, https://ap.rdcpix.com/fixture-2.jpg, http://evil.example/x.jpg',
        'text' => 'Handyman special, bring all offers.', 'property_url' => 'https://www.realtor.com/realestateandhomes-detail/7-Swarm-Ln',
    ], $overrides);
}

function swarmFake(array $answer, bool $flush = true): void
{
    $script = tempnam(sys_get_temp_dir(), 'sw');
    file_put_contents($script, "#!/bin/sh\ncat >/dev/null\ncat <<'JSON'\n".json_encode($answer)."\nJSON\n");
    chmod($script, 0755);
    config(['workspace.real_estate.homeharvest.python' => $script]);
    if ($flush) {
        Cache::flush();
    }
}

it('works out a quick wholesale read from listing data', function () {
    $deal = Swarm::deal(['provider_id' => 'x', 'address_line' => '7 Swarm Ln', 'city' => 'Testville', 'state' => 'IN', 'zip' => '46999', 'lat' => 1, 'lng' => 2,
        'beds' => 3, 'baths' => 1, 'sqft' => 1000, 'year_built' => 1955, 'estimate' => 200000, 'description' => 'Handyman special, bring all offers.',
        'listing' => ['status' => 'expired', 'price' => 90000, 'days_on_market' => 120], 'photos' => []], 'off');

    // Heavy work from "handyman": $50 × 1,000 sqft. 70% of $200,000 = $140,000, less $50,000 = $90,000.
    expect($deal['rehab_level'])->toBe('heavy')
        ->and($deal['rehab'])->toBe(50000)
        ->and($deal['max_offer'])->toBe(90000)
        ->and($deal['spread'])->toBe(0)
        ->and($deal['signals'])->toContain('120 days on market')
        ->and(implode(' ', $deal['signals']))->toContain('handyman')->toContain('bring all offers');

    expect(Swarm::arvFromComps(1000, [['sold_price' => 180000, 'sqft' => 1000], ['sold_price' => 220000, 'sqft' => 1000], ['sold_price' => 900000, 'sqft' => 1000]]))->toBe(220000)
        ->and(Swarm::arvFromComps(null, [['sold_price' => 1, 'sqft' => 1000]]))->toBeNull();
});

it('reads a whole area as deals, houses only, with safe photos, and saves nothing', function () {
    swarmFake(['rows' => [
        swarmRow(),
        swarmRow(['full_street_line' => '9 Empty Lot', 'style' => 'LAND', 'sqft' => null]),
        swarmRow(['full_street_line' => '11 Tidy Ct', 'year_built' => 2015, 'text' => 'Move-in ready.', 'list_price' => 260000, 'days_on_mls' => 10]),
    ]]);
    $before = DB::table('re_properties')->count();

    $response = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.real_estate.swarm.run'), ['location' => 'Testville, IN', 'market' => 'off', 'batch' => 'expired', 'limit' => 50])->assertOk();

    $deals = collect($response->json('deals'));
    expect($deals->pluck('address')->all())->toBe(['7 Swarm Ln', '11 Tidy Ct'])
        ->and($deals[0]['photos'])->toBe(['https://ap.rdcpix.com/fixture-1.jpg', 'https://ap.rdcpix.com/fixture-2.jpg'])
        ->and($deals[1]['rehab_level'])->toBe('light')
        ->and(DB::table('re_properties')->count())->toBe($before);
});

it('pulls comps for a deal and saves it with its photos only when asked', function () {
    swarmFake(['rows' => [swarmRow()]]);
    $key = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.real_estate.swarm.run'), ['location' => 'Testville, IN', 'market' => 'off', 'batch' => 'expired', 'limit' => 10])->json('deals.0.key');

    swarmFake(['rows' => [
        swarmRow(['full_street_line' => '1 Sold St', 'status' => 'SOLD', 'sold_price' => 190000, 'last_sold_date' => '2026-11-02', 'latitude' => 39.712, 'sqft' => 1000]),
        swarmRow(['full_street_line' => '2 Sold St', 'status' => 'SOLD', 'sold_price' => 210000, 'last_sold_date' => '2026-10-02', 'sqft' => 1000]),
        swarmRow(['full_street_line' => '3 Unsold St', 'status' => 'SOLD', 'sold_price' => null]),
    ]], flush: false);
    $comps = test()->postJson(route('admin.workspace.real_estate.swarm.comps'), ['key' => $key]);
    $comps->assertOk();
    expect(collect($comps->json('comps'))->pluck('address')->sort()->values()->all())->toBe(['1 Sold St', '2 Sold St'])
        ->and($comps->json('arv'))->toBe(200000);

    $saved = test()->postJson(route('admin.workspace.real_estate.swarm.save'), ['key' => $key, 'arv' => 200000, 'rehab' => 40000, 'pct' => 70])->assertOk();
    $row = DB::table('re_properties')->find($saved->json('id'));
    $fields = json_decode($row->fields, true);
    expect($row->address_line)->toBe('7 Swarm Ln')
        ->and($fields['swarm']['photos'])->toHaveCount(2)
        ->and($fields['swarm']['rehab'])->toBe(40000)
        ->and($saved->json('analyze'))->toContain('/'.$row->id);
});

it('estimates repairs from photos with the AI and caches the answer', function () {
    config(['workspace.ai.key' => 'test-key']);
    Http::fake(['*/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
        'items' => [['area' => 'Kitchen', 'condition' => 'Needs replacement', 'note' => 'Old cabinets', 'cost' => 12345, 'photo' => 2], ['area' => 'Roof', 'condition' => 'Poor', 'cost' => 9000, 'photo' => 9]],
        'confidence' => 70, 'summary' => 'Medium rehab.',
    ])]]]])]);
    $deal = Swarm::deal(['provider_id' => 'r', 'address_line' => '7 Swarm Ln', 'city' => 'Testville', 'state' => 'IN', 'zip' => '46999', 'lat' => 1, 'lng' => 2, 'beds' => 3, 'baths' => 1,
        'sqft' => 1000, 'year_built' => 1955, 'estimate' => 200000, 'description' => 'Old house.', 'listing' => ['status' => 'expired', 'price' => 90000],
        'photos' => ['https://ap.rdcpix.com/a.jpg', 'https://ap.rdcpix.com/b.jpg']], 'off');
    Swarm::remember([$deal]);

    $first = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.real_estate.swarm.repairs'), ['key' => $deal['key']])->assertOk();
    test()->postJson(route('admin.workspace.real_estate.swarm.repairs'), ['key' => $deal['key']])->assertOk();

    expect($first->json('total'))->toBe(21300)
        ->and($first->json('items.0.photo'))->toBe('https://ap.rdcpix.com/b.jpg')
        ->and($first->json('items.1.photo'))->toBeNull()
        ->and($first->json('confidence'))->toBe(70);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => collect($r['messages'][0]['content'])->where('type', 'image_url')->count() === 2);
});

it('keeps Swarm out of workspaces without wholesaling', function () {
    Wholesaling::setEnabled(false, null);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.real_estate.swarm.run'), ['location' => 'Testville, IN', 'market' => 'off', 'batch' => 'expired', 'limit' => 10])->assertNotFound();
    test()->get(route('admin.workspace.real_estate.swarm'))->assertOk()->assertDontSee('Run swarm');
});

it('puts a swarm lead on a pipeline once, and its house photo shows on the board', function () {
    $pipeline = DB::table('lead_pipelines')->whereRaw('LOWER(name) = ?', ['wholesaling'])->first();
    if (! $pipeline) {
        $pipelineId = DB::table('lead_pipelines')->insertGetId(['name' => 'Wholesaling', 'is_default' => 0, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['New lead', 'Offer made', 'Under contract'] as $i => $name) {
            DB::table('lead_pipeline_stages')->insert(['code' => 'ws-'.$i.'-'.uniqid(), 'name' => $name, 'probability' => 10, 'sort_order' => $i + 1, 'lead_pipeline_id' => $pipelineId]);
        }
        $pipeline = DB::table('lead_pipelines')->find($pipelineId);
    }
    swarmFake(['rows' => [swarmRow(['full_street_line' => '99 Pipeline Way'])]]);
    $run = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.real_estate.swarm.run'), ['location' => 'Testville, IN', 'market' => 'off', 'batch' => 'expired', 'limit' => 10])->assertOk();
    $key = $run->json('deals.0.key');

    test()->get(route('admin.workspace.real_estate.swarm'))->assertOk()->assertSee('"pipelines"', false)->assertSee('Wholesaling');

    $added = test()->postJson(route('admin.workspace.real_estate.swarm.save'), ['key' => $key, 'arv' => 200000, 'rehab' => 30000, 'pct' => 70, 'pipeline_id' => $pipeline->id, 'offer' => 110000])->assertOk();
    $lead = DB::table('leads')->find($added->json('deal_id'));
    $property = DB::table('re_properties')->find($added->json('id'));
    expect($lead->lead_pipeline_id)->toBe($pipeline->id)
        ->and((int) $lead->lead_value)->toBe(110000)
        ->and($lead->title)->toContain('99 Pipeline Way')
        ->and($property->opportunity_id)->toBe($lead->id)
        ->and($added->json('message'))->toBe('Added to Wholesaling.');

    $again = test()->postJson(route('admin.workspace.real_estate.swarm.save'), ['key' => $key, 'pipeline_id' => $pipeline->id])->assertOk();
    expect($again->json('deal_id'))->toBe($lead->id)->and($again->json('message'))->toBe('Already on Wholesaling.');

    test()->get(route('admin.workspace.opportunities.index', ['pipeline' => $pipeline->id]))->assertOk()
        ->assertSee('class="ws-deal-photo"', false)->assertSee('https://ap.rdcpix.com/fixture-1.jpg', false);
});

it('keeps repairs under a share of ARV so cheap houses still get a real max offer', function () {
    $deal = Swarm::deal(['provider_id' => 'c', 'address_line' => '9 Cheap St', 'city' => 'Testville', 'state' => 'MI', 'zip' => '48999', 'lat' => 1, 'lng' => 2,
        'beds' => 3, 'baths' => 1, 'sqft' => 1152, 'year_built' => 1940, 'estimate' => 64000, 'description' => 'Investor special, sold as-is.',
        'listing' => ['status' => 'active', 'price' => 34900], 'photos' => []], 'off');

    // Heavy at $50/sqft would be $57,600, more than 70% of ARV ($44,800), so the offer was $0. Capped at 40% of ARV: $25,600.
    expect($deal['rehab'])->toBe(25600)
        ->and($deal['max_offer'])->toBe(19200)
        ->and(Swarm::rehab('medium', 1152, 64000))->toBe(16000)
        ->and(Swarm::rehab('light', 1000, 400000))->toBe(15000)
        ->and(Swarm::rehab('heavy', null, 64000))->toBeNull();
});
