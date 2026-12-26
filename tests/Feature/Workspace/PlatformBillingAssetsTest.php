<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Webkul\Contact\Models\Organization;
use Webkul\Workspace\Platform\AssetResolver;
use Webkul\Workspace\Platform\BillingService;
use Webkul\Workspace\Repositories\ConnectionRepository;

uses(DatabaseTransactions::class);
beforeEach(fn () => Queue::fake());
it('normalizes recurring subscription values while keeping pilots and captured payments separate', function () {
    $connection = app(ConnectionRepository::class)->create(['kind' => 'billing', 'provider' => 'stripe', 'user_id' => getDefaultAdmin()->id, 'address' => 'acct_test', 'credentials' => [], 'data' => ['enabled' => true]]);
    $billing = app(BillingService::class);
    $subscription = ['id' => 'sub_test', 'customer' => 'cus_test', 'status' => 'active', 'currency' => 'usd', 'items' => ['data' => [['quantity' => 2, 'price' => ['id' => 'price_year', 'unit_amount' => 120000, 'currency' => 'usd', 'recurring' => ['interval' => 'year', 'interval_count' => 1]]]]]];
    $billing->subscription($connection, $subscription);
    expect((float) DB::table('workspace_subscriptions')->where('external_id', 'sub_test')->value('mrr_minor'))->toBe(20000.0);
    expect(DB::table('workspace_receipts')->where('connection_id', $connection->id)->count())->toBe(0);
    $subscription['items']['data'][0]['price']['recurring']['usage_type'] = 'metered';
    $billing->subscription($connection, $subscription);
    expect(DB::table('workspace_subscriptions')->where('external_id', 'sub_test')->value('mrr_minor'))->toBeNull();
    $billing->charge($connection, ['id' => 'ch_pilot', 'customer' => 'cus_test', 'amount' => 50000, 'amount_captured' => 50000, 'amount_refunded' => 10000, 'currency' => 'usd', 'paid' => true, 'captured' => true, 'created' => time()]);
    $billing->charge($connection, ['id' => 'ch_pilot', 'customer' => 'cus_test', 'amount' => 50000, 'amount_captured' => 50000, 'amount_refunded' => 10000, 'currency' => 'usd', 'paid' => true, 'captured' => true, 'created' => time()]);
    expect(DB::table('workspace_receipts')->where('connection_id', $connection->id)->count())->toBe(1);
});
it('stores verified image bytes durably and blocks non image and private network assets', function () {
    $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j8lEAAAAASUVORK5CYII=');
    $asset = app(AssetResolver::class)->store($bytes);
    expect($asset['content'])->not->toContain(base64_encode($bytes));
    $org = Organization::create(['name' => uniqid('Logo fixture '), 'user_id' => getDefaultAdmin()->id]);
    DB::table('workspace_assets')->insert($asset + ['entity_type' => 'organization', 'entity_id' => $org->id, 'source' => 'manual', 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.assets.show', ['organization', $org->id]))->assertOk()->assertHeader('Content-Type', 'image/png');
    expect(fn () => app(AssetResolver::class)->store('<svg onload="alert(1)"></svg>'))->toThrow(RuntimeException::class);
    expect(fn () => app(AssetResolver::class)->download('https://127.0.0.1/private'))->toThrow(RuntimeException::class);
});
it('renders customer billing and calendar screens without inventing connected metrics', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.customers.index'))->assertOk();
    test()->get(route('admin.workspace.billing.index'))->assertOk()->assertSee('Restricted key (rk_live_');
    test()->get(route('admin.workspace.calendar.index'))->assertOk()->assertSee('See your meetings next to your leads')->assertSee('Connect Google Calendar');
    test()->get(route('admin.workspace.revenue.index'))->assertOk()->assertSee('Connect billing')->assertDontSee('$1');
});
