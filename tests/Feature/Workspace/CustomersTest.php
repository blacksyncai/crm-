<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\Customer;
use Webkul\Workspace\Platform\CustomerLedger;
use Webkul\Workspace\Platform\RevenueMetrics;

uses(DatabaseTransactions::class);

function customersUser(string $type = 'all', array $permissions = []): User
{
    $role = Role::create(['name' => 'cu-'.uniqid(), 'description' => 'test', 'permission_type' => $type, 'permissions' => $type === 'all' ? null : $permissions]);

    return User::create(['name' => 'Cu '.uniqid(), 'email' => uniqid('cu-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);
}

function customerFor(User $owner, string $name, array $attributes = []): Customer
{
    $orgId = DB::table('organizations')->insertGetId(['name' => $name, 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);

    return Customer::create($attributes + ['organization_id' => $orgId, 'customer_type' => 'managed', 'lifecycle' => 'active']);
}

it('saves MRR typed into the list and logs payments into cash collected', function () {
    $user = customersUser();
    $this->actingAs($user, 'user');
    $customer = customerFor($user, 'Northwind '.uniqid());

    $this->postJson(route('admin.workspace.customers.save', $customer->id), ['mrr' => '$1,500.50'])
        ->assertOk()->assertJson(['ok' => true, 'mrr_source' => 'manual']);
    expect($customer->fresh()->mrr_minor)->toBe(150050);

    $this->post(route('admin.workspace.customers.payments.store', $customer->id), ['amount' => '1,200', 'paid_at' => now()->toDateString(), 'method' => 'bank_transfer', 'note' => 'Invoice 14'])->assertRedirect();
    $this->post(route('admin.workspace.customers.payments.store', $customer->id), ['amount' => '300.25', 'paid_at' => now()->subMonth()->toDateString()])->assertRedirect();

    $row = CustomerLedger::present(CustomerLedger::query(null)->where('c.id', $customer->id)->first());
    expect($row->cash_minor)->toBe(150025)
        ->and($row->effective_mrr_minor)->toBe(150050)
        ->and($customer->fresh()->started_at)->not->toBeNull();

    $html = $this->get(route('admin.workspace.customers.index'))->assertOk()->getContent();
    expect($html)->toContain('Collected this month')->toContain('$1,500.25')->toContain('Log payment')->toContain('Import CSV')->toContain('Export CSV');

    $detail = $this->get(route('admin.workspace.customers.show', $customer->id))->assertOk()->getContent();
    expect($detail)->toContain('Invoice 14')->toContain('$1,500.50')->toContain('Bank transfer');

    $payment = DB::table('workspace_customer_payments')->where('customer_id', $customer->id)->first();
    $this->delete(route('admin.workspace.customers.payments.delete', [$customer->id, $payment->id]))->assertRedirect();
    expect(DB::table('workspace_customer_payments')->where('customer_id', $customer->id)->count())->toBe(1);

    // Clearing the field removes the manual figure.
    $this->postJson(route('admin.workspace.customers.save', $customer->id), ['mrr' => null])->assertOk();
    expect($customer->fresh()->mrr_minor)->toBeNull();
});

it('rejects amounts that are not money', function () {
    $user = customersUser();
    $this->actingAs($user, 'user');
    $customer = customerFor($user, 'Badnum '.uniqid());

    $this->postJson(route('admin.workspace.customers.save', $customer->id), ['mrr' => 'lots'])->assertStatus(422);
    $this->post(route('admin.workspace.customers.payments.store', $customer->id), ['amount' => '0', 'paid_at' => now()->toDateString()])->assertSessionHasErrors('amount');
    $this->post(route('admin.workspace.customers.payments.store', $customer->id), ['amount' => '10', 'paid_at' => now()->addWeek()->toDateString()])->assertSessionHasErrors('paid_at');
});

it('keeps money away from users without the finance permission', function () {
    $owner = customersUser();
    $customer = customerFor($owner, 'Hidden '.uniqid(), ['mrr_minor' => 99900]);
    $user = customersUser('custom', ['workspace', 'workspace.edit', 'workspace.export']);
    $this->actingAs($user, 'user');

    $html = $this->get(route('admin.workspace.customers.index'))->assertOk()->getContent();
    expect($html)->not->toContain('Collected this month')->not->toContain('$999')->not->toContain('Add MRR');

    $this->postJson(route('admin.workspace.customers.save', $customer->id), ['mrr' => '5'])->assertForbidden();
    $this->postJson(route('admin.workspace.customers.save', $customer->id), ['lifecycle' => 'at_risk'])->assertOk();
    expect($this->post(route('admin.workspace.customers.payments.store', $customer->id), ['amount' => '5', 'paid_at' => now()->toDateString()])->status())->toBeIn([401, 403]);
    expect(DB::table('workspace_customer_payments')->where('customer_id', $customer->id)->count())->toBe(0);

    $csv = $this->get(route('admin.workspace.customers.export'))->assertOk()->streamedContent();
    expect(strtok($csv, "\n"))->not->toContain('MRR')->not->toContain('Cash');
});

it('exports a CSV and imports it back without double counting cash', function () {
    $user = customersUser();
    $this->actingAs($user, 'user');
    $name = 'Roundtrip-'.uniqid();
    $customer = customerFor($user, $name, ['mrr_minor' => 50000, 'started_at' => '2026-01-15']);
    DB::table('workspace_customer_payments')->insert(['customer_id' => $customer->id, 'amount_minor' => 100000, 'currency' => 'USD', 'paid_at' => '2026-11-01', 'created_at' => now(), 'updated_at' => now()]);

    $csv = $this->get(route('admin.workspace.customers.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('Customer,Lifecycle,Type,"Customer since",Renews,MRR,Currency,"MRR source","Cash collected","Last payment",Owner,Notes')
        ->toContain($name.',active,managed,2026-01-15,,500.00,USD,manual,1000.00,2026-11-01');

    // Same file back in: nothing changes.
    $lines = collect(explode("\n", trim($csv)))->filter(fn ($l, $i) => $i === 0 || str_starts_with($l, $name));
    $this->post(route('admin.workspace.customers.import'), ['file' => UploadedFile::fake()->createWithContent('c.csv', $lines->implode("\n"))])->assertRedirect();
    $rows = session('customer_import')['rows'];
    expect($rows)->toHaveCount(1)->and($rows[0]['action'])->toBe('unchanged');

    // A spreadsheet with new numbers, a new company and a lower cash total.
    $other = 'Fresh Co '.uniqid();
    $file = "Company,MRR,Cash collected,Status,Customer since\n{$name},\"$750\",1500,At risk,2026-01-15\n{$other},200,600,active,03/01/2026\n=cmd(),1,1,active,\n";
    $this->post(route('admin.workspace.customers.import'), ['file' => UploadedFile::fake()->createWithContent('d.csv', $file)])->assertRedirect(route('admin.workspace.customers.index', ['import' => 1]));
    $import = session('customer_import');
    expect($import['rows'][0]['changes'])->toMatchArray(['mrr_minor' => 75000, 'payment_minor' => 50000, 'lifecycle' => 'at_risk'])
        ->and($import['rows'][1]['action'])->toBe('create_company');

    $this->get(route('admin.workspace.customers.index', ['import' => 1]))->assertOk()->assertSee('Check the import')->assertSee('New company');

    $this->post(route('admin.workspace.customers.import.apply'), ['token' => $import['token'], 'create_companies' => 1])->assertRedirect()->assertSessionHas('success');

    $customer->refresh();
    expect($customer->mrr_minor)->toBe(75000)->and($customer->lifecycle)->toBe('at_risk')
        ->and((int) DB::table('workspace_customer_payments')->where('customer_id', $customer->id)->sum('amount_minor'))->toBe(150000);
    $fresh = Customer::where('organization_id', DB::table('organizations')->where('name', $other)->value('id'))->first();
    expect($fresh)->not->toBeNull()->and($fresh->mrr_minor)->toBe(20000)->and($fresh->started_at->toDateString())->toBe('2026-03-01');
    expect(session('customer_import'))->toBeNull();

    // A preview token can't be replayed.
    $this->post(route('admin.workspace.customers.import.apply'), ['token' => $import['token']])->assertStatus(410);
});

it('neutralises spreadsheet formulas in the export', function () {
    $user = customersUser();
    $this->actingAs($user, 'user');
    customerFor($user, '=HYPERLINK("x") '.uniqid());

    $csv = $this->get(route('admin.workspace.customers.export'))->streamedContent();
    expect($csv)->toContain("'=HYPERLINK")->not->toMatch('/^=HYPERLINK/m');
});

it('adds a customer by company name, reusing an existing company', function () {
    $user = customersUser();
    $this->actingAs($user, 'user');
    $name = 'Existing Org '.uniqid();
    $orgId = DB::table('organizations')->insertGetId(['name' => $name, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

    $this->post(route('admin.workspace.customers.create'), ['name' => strtoupper($name), 'mrr' => '900', 'lifecycle' => 'active', 'stay' => 1])->assertRedirect()->assertSessionHas('success');
    $customer = Customer::where('organization_id', $orgId)->first();
    expect($customer)->not->toBeNull()->and($customer->mrr_minor)->toBe(90000);

    $this->post(route('admin.workspace.customers.create'), ['name' => 'Brand New '.uniqid(), 'stay' => 1])->assertRedirect();
    expect(Customer::count())->toBeGreaterThanOrEqual(2);
});

it('counts manual MRR and payments in revenue, with a team figure replacing Stripe for that customer', function () {
    $user = customersUser();
    $this->actingAs($user, 'user');
    DB::table('workspace_customer_payments')->delete();
    DB::table('workspace_customers')->update(['mrr_minor' => null]);
    $a = customerFor($user, 'Rev A '.uniqid(), ['mrr_minor' => 100000]);
    customerFor($user, 'Rev B '.uniqid(), ['mrr_minor' => 50000, 'lifecycle' => 'churned']);
    DB::table('workspace_customer_payments')->insert(['customer_id' => $a->id, 'amount_minor' => 100000, 'currency' => 'USD', 'paid_at' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

    $metrics = app(RevenueMetrics::class)->data(null, now()->startOfMonth(), now(), 'USD');
    expect($metrics['available'])->toBeTrue()
        ->and($metrics['mrr'])->toEqual(1000)
        ->and($metrics['arr'])->toEqual(12000)
        ->and($metrics['collected'])->toEqual(1000);

    $this->get(route('admin.workspace.revenue.index'))->assertOk()->assertSee('your team entered');
});
