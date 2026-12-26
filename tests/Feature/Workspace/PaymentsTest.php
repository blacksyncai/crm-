<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Jobs\SyncBilling;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Platform\BillingService;
use Webkul\Workspace\Tenancy\Provisioner;

uses(DatabaseTransactions::class);

/** Made-up Square ids, token and customer; Square's API is faked. */
it('connects Square after checking the token, then syncs customers and payments onto CRM customers', function () {
    Connection::where('kind', 'billing')->where('provider', 'square')->delete();
    $user = getDefaultAdmin();
    $company = Organization::create(['name' => 'Square Customer Co', 'user_id' => $user->id]);
    Person::create(['name' => 'Kai Example', 'organization_id' => $company->id, 'user_id' => $user->id, 'emails' => [['value' => 'kai@square-fixture.test', 'label' => 'work']], 'contact_numbers' => []]);
    Http::fake([
        'connect.squareup.com/v2/merchants/me' => Http::sequence()->push(['merchant' => ['id' => 'MLFIXTURE1', 'business_name' => 'Fixture Shop']])->push([], 401),
        'connect.squareup.com/v2/customers*' => Http::response(['customers' => [['id' => 'SQC1', 'email_address' => 'kai@square-fixture.test', 'given_name' => 'Kai'], ['id' => 'SQC2', 'email_address' => 'nobody@square-fixture.test']]]),
        'connect.squareup.com/v2/payments*' => Http::response(['payments' => [
            ['id' => 'SQP1', 'customer_id' => 'SQC1', 'status' => 'COMPLETED', 'amount_money' => ['amount' => 25000, 'currency' => 'USD'], 'created_at' => now()->subDay()->toIso8601String()],
            ['id' => 'SQP2', 'customer_id' => 'SQC1', 'status' => 'FAILED', 'amount_money' => ['amount' => 900, 'currency' => 'USD'], 'created_at' => now()->toIso8601String()],
        ]]),
    ]);

    test()->actingAs($user, 'user')->post(route('admin.workspace.billing.square'), ['access_token' => str_repeat('x', 40), 'environment' => 'production'])->assertSessionHasNoErrors();
    $connection = Connection::where('kind', 'billing')->where('provider', 'square')->firstOrFail();
    expect($connection->data['name'])->toBe('Fixture Shop')
        ->and(DB::table('workspace_connections')->where('id', $connection->id)->value('credentials'))->not->toContain(str_repeat('x', 40));

    (new SyncBilling($connection->id))->handle(app(BillingService::class));

    $customerId = DB::table('workspace_customers')->where('organization_id', $company->id)->value('id');
    expect($customerId)->not->toBeNull()
        ->and(DB::table('workspace_receipts')->where('connection_id', $connection->id)->where('status', 'collected')->value('amount_minor'))->toBe(25000)
        ->and(DB::table('workspace_receipts')->where('external_id', 'SQP1')->value('customer_id'))->toBe($customerId)
        ->and(DB::table('workspace_billing_links')->where('external_customer_id', 'SQC2')->value('status'))->toBe('unmatched')
        ->and($connection->fresh()->status)->toBe('connected');

    test()->post(route('admin.workspace.billing.square'), ['access_token' => str_repeat('y', 40), 'environment' => 'production'])->assertSessionHasErrors('access_token');
    test()->get(route('admin.workspace.billing.index'))->assertOk()->assertSee('Fixture Shop')->assertSee('$250.00')->assertSee('Something else');
});

it('starts a new workspace with only its own industry, not BlackSync\'s prospecting list', function () {
    DB::table('workspace_industry_assignments')->delete();
    expect(DB::table('workspace_industries')->where('name', 'Funeral Homes')->exists())->toBeTrue();

    Provisioner::ownIndustries('other', 'Pool Cleaning');

    expect(DB::table('workspace_industries')->pluck('name')->all())->toBe(['Pool Cleaning']);
});

it('drops the unused stock pipeline from a new workspace but keeps one that has deals', function () {
    $keep = DB::table('lead_pipelines')->insertGetId(['name' => 'Pool Cleaning Sales', 'is_default' => 1, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
    $stock = DB::table('lead_pipelines')->where('name', 'Default Pipeline')->value('id')
        ?? DB::table('lead_pipelines')->insertGetId(['name' => 'Default Pipeline', 'is_default' => 0, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $stock, 'name' => 'New '.uniqid(), 'code' => 'new-'.uniqid(), 'sort_order' => 99, 'probability' => 10]);
    if (DB::table('leads')->where('lead_pipeline_id', $stock)->exists()) {
        test()->markTestSkipped('This database has deals on its Default Pipeline.');
    }

    Provisioner::dropStockPipeline($keep);

    expect(DB::table('lead_pipelines')->where('id', $stock)->exists())->toBeFalse()
        ->and(DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $stock)->exists())->toBeFalse()
        ->and(DB::table('lead_pipelines')->where('id', $keep)->exists())->toBeTrue();
});
