<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Platform\CampaignEnrollment;
use Webkul\Workspace\RealEstate\PropertySearch;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\Repositories\ConnectionRepository;

uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    config(['workspace.dataskip.key' => 'pc_test_key', 'workspace.dataskip.passcode_hash' => bcrypt('9999')]);
});

function wlProperty(array $o = []): int
{
    $direct = array_intersect_key($o, array_flip(['est_value', 'last_sale_date', 'last_sale_price', 'owner_occupied']));
    $id = app(PropertyStore::class)->upsert('csv', array_merge(['provider_id' => uniqid('wl'), 'address_line' => uniqid().' Elm St', 'city' => 'Brockton', 'state' => 'MA', 'zip' => '02301',
        'lat' => 42.08, 'lng' => -71.02, 'owner_names' => ['Quick List Owner'], 'owner_type' => 'individual'], array_diff_key($o, $direct)), false);
    $direct && DB::table('re_properties')->where('id', $id)->update($direct);

    return $id;
}

it('saves a one-tap quick list with every match, not just the map view', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $equity = wlProperty(['last_sale_date' => now()->subYears(12)->toDateString(), 'last_sale_price' => 150000, 'est_value' => 400000]);
    $recent = wlProperty(['last_sale_date' => now()->subYears(2)->toDateString(), 'last_sale_price' => 350000, 'est_value' => 400000]);
    $absent = wlProperty(['owner_occupied' => false]);

    $res = $this->postJson(route('admin.workspace.real_estate.lists.quick'), ['filters' => ['quick' => 'high_equity']])->assertOk();
    $members = DB::table('re_list_members')->where('list_id', $res->json('id'))->pluck('property_id')->all();
    expect($members)->toContain($equity)->not->toContain($recent)->not->toContain($absent);
    expect($res->json('name'))->toStartWith('Likely high equity');

    $abs = $this->postJson(route('admin.workspace.real_estate.lists.quick'), ['filters' => ['quick' => 'absentee']])->assertOk();
    expect(DB::table('re_list_members')->where('list_id', $abs->json('id'))->pluck('property_id')->all())->toContain($absent)->not->toContain($equity);

    $this->postJson(route('admin.workspace.real_estate.lists.quick'), ['filters' => []])->assertStatus(422);
});

it('filters by distress markers', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $marked = wlProperty();
    $plain = wlProperty();
    DB::table('re_properties')->where('id', $marked)->update(['distress' => json_encode(['tax_delinquent' => true])]);
    $ids = PropertySearch::query(PropertySearch::filters(['distress' => 'tax_delinquent']))->pluck('p.id')->all();
    expect($ids)->toContain($marked)->not->toContain($plain);
});

it('shows ARV and a 70 percent offer on each property', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $id = wlProperty(['est_value' => 300000]);
    $this->getJson(route('admin.workspace.real_estate.show', $id))->assertOk()
        ->assertJsonPath('offer.arv', 300000)->assertJsonPath('offer.max_offer', 210000)->assertJsonPath('offer.opening_offer', 189000);
});

it('pushes a skip-traced list into a paused campaign, skips Do Not Call numbers and never starts it', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $connection = app(ConnectionRepository::class)->create(['kind' => 'native', 'provider' => 'blacksync', 'address' => (string) Str::uuid(), 'user_id' => getDefaultAdmin()->id, 'status' => 'connected',
        'credentials' => ['access_token' => 'native-test-token', 'expires_at' => time() + 3600, 'webhook_secret' => str_repeat('n', 40)],
        'data' => ['account_id' => (string) Str::uuid(), 'account_type' => 'internal', 'allow_write' => true]]);
    $good = wlProperty();
    $dnc = wlProperty();
    $none = wlProperty();
    foreach ([$good => ['number' => '+15085550111', 'dnc' => false], $dnc => ['number' => '+15085550112', 'dnc' => true]] as $pid => $phone) {
        DB::table('re_skip_traces')->insert(['property_id' => $pid, 'source' => 'dataskip', 'found' => true, 'owner_name' => 'Owner '.$pid,
            'phones' => json_encode([$phone + ['type' => 'mobile']]), 'emails' => json_encode([]), 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $list = DB::table('re_lists')->insertGetId(['name' => 'Push test', 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([$good, $dnc, $none] as $pid) {
        DB::table('re_list_members')->insert(['list_id' => $list, 'property_id' => $pid, 'created_at' => now()]);
    }
    $campaign = (string) Str::uuid();
    Http::fake(function ($request) use ($campaign) {
        $tool = $request['params']['name'];

        return Http::response(['jsonrpc' => '2.0', 'result' => ['structuredContent' => match ($tool) {
            'list_campaigns' => ['campaigns' => [['id' => $campaign, 'name' => 'Sellers', 'status' => 'paused', 'direction' => 'outbound'], ['id' => 'x', 'name' => 'Live', 'status' => 'active', 'direction' => 'outbound']]],
            'get_campaign' => ['id' => $campaign, 'direction' => 'outbound', 'status' => 'paused', 'name' => 'Sellers'],
            'list_contacts' => ['total' => 0, 'contacts' => []],
            'add_contacts' => ['added' => 1, 'failed' => []],
            default => throw new RuntimeException('Unexpected tool '.$tool),
        }]]);
    });

    $this->getJson(route('admin.workspace.real_estate.campaigns'))->assertOk()->assertJsonCount(1, 'campaigns')->assertJsonPath('campaigns.0.name', 'Sellers');
    $before = DB::table('persons')->count();
    $this->postJson(route('admin.workspace.real_estate.lists.campaign', $list), ['campaign_id' => $campaign])->assertOk()
        ->assertJsonPath('preview.new_contacts', 1)->assertJsonPath('preview.no_number', 2);
    expect(DB::table('persons')->count())->toBe($before);
    Http::assertNotSent(fn ($r) => (json_decode($r->body(), true)['params']['name'] ?? null) === 'add_contacts');

    $this->postJson(route('admin.workspace.real_estate.lists.campaign', $list), ['campaign_id' => $campaign, 'confirmed' => true])->assertOk()->assertJsonPath('added', 1);
    Http::assertSent(fn ($r) => (json_decode($r->body(), true)['params']['arguments']['contacts'][0]['phone'] ?? null) === '+15085550111');
    Http::assertNotSent(fn ($r) => in_array(json_decode($r->body(), true)['params']['name'] ?? null, ['start_campaign', 'call_campaign_contacts', 'call_contact', 'trigger_call', 'update_campaign']));
    expect(DB::table('re_properties')->where('id', $good)->value('person_id'))->not->toBeNull();
    expect(DB::table('re_properties')->where('id', $dnc)->value('person_id'))->toBeNull();
});

it('never enrolls a number labelled Do Not Call', function () {
    $connection = app(ConnectionRepository::class)->create(['kind' => 'native', 'provider' => 'blacksync', 'address' => (string) Str::uuid(), 'user_id' => getDefaultAdmin()->id, 'status' => 'connected',
        'credentials' => ['access_token' => 't', 'expires_at' => time() + 3600, 'webhook_secret' => str_repeat('n', 40)], 'data' => ['account_id' => (string) Str::uuid(), 'account_type' => 'internal']]);
    $person = Person::create(['name' => 'DNC Only', 'user_id' => getDefaultAdmin()->id, 'contact_numbers' => [['label' => 'mobile dnc', 'value' => '+15085550113']], 'emails' => []]);
    Http::fake();
    $row = app(CampaignEnrollment::class)->preview($connection, $person, (string) Str::uuid());
    expect($row['eligible'])->toBeFalse()->and($row['reason'])->toBe('Only Do Not Call numbers on file');
    Http::assertNothingSent();
});
