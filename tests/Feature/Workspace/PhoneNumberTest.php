<?php

use Illuminate\Support\Facades\Http;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Services\Connections;

beforeEach(function () {
    config(['workspace.mailboxes.plivo' => ['auth_id' => 'MATESTACCOUNT', 'auth_token' => 'test-token']]);
    Connection::query()->where('kind', 'settings')->whereIn('provider', ['plivo', 'agent_phone'])->delete();
});

afterEach(function () {
    Connection::query()->where('kind', 'settings')->whereIn('provider', ['plivo', 'agent_phone'])->delete();
});

function fakePlivo(array $extra = []): void
{
    Http::fake($extra + [
        'api.plivo.com/v1/Account/MATESTACCOUNT/Number/*' => Http::response(['meta' => ['next' => null], 'objects' => [['number' => '18014355597', 'region' => 'Utah, UNITED STATES', 'voice_enabled' => true, 'sms_enabled' => true, 'alias' => null]]]),
        'api.plivo.com/v1/Account/MATESTACCOUNT/PhoneNumber/?*' => Http::response(['objects' => [['number' => '14155550101', 'city' => 'San Francisco', 'region' => 'California', 'monthly_rental_rate' => '0.50000', 'setup_rate' => '0.00000', 'voice_enabled' => true, 'sms_enabled' => true, 'restriction' => '']]]),
        'api.plivo.com/v1/Account/MATESTACCOUNT/Application/*' => Http::response(['objects' => [['app_id' => '555', 'app_name' => 'BlackSync CRM', 'answer_url' => 'old']]]),
        'api.plivo.com/v1/Account/MATESTACCOUNT/Application/555/' => Http::response(['message' => 'changed']),
        'api.plivo.com/v1/Account/MATESTACCOUNT/PhoneNumber/14155550101/' => Http::response(['status' => 'fulfilled', 'numbers' => [['number' => '14155550101', 'status' => 'Success']]], 201),
    ]);
}

it('lists owned numbers and searches by area code', function () {
    fakePlivo();
    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.phone_numbers.index', ['area_code' => '415']))
        ->assertOk()
        ->assertSee('+18014355597')
        ->assertSee('+14155550101')
        ->assertSee('San Francisco')
        ->assertSee('$0.50/month', false);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'PhoneNumber/') && $request['pattern'] === '415' && $request['country_iso'] === 'US');
});

it('uses an owned number as the caller id without changing its routing', function () {
    fakePlivo();
    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.phone_numbers.select'), ['number' => '+18014355597'])
        ->assertOk();

    expect(app(Connections::class)->settings('plivo')['from_number'])->toBe('+18014355597');
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

it('refuses a caller id that is not on the account', function () {
    fakePlivo();
    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.phone_numbers.select'), ['number' => '+15555550000'])
        ->assertUnprocessable();
});

it('rents a number only when confirmed and routes it to the crm', function () {
    fakePlivo();
    $admin = getDefaultAdmin();
    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone_numbers.buy'), ['number' => '+14155550101'])->assertUnprocessable();
    Http::assertNothingSent();

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.phone_numbers.buy'), ['number' => '+14155550101', 'confirm' => '1'])->assertOk();

    expect(app(Connections::class)->settings('plivo')['from_number'])->toBe('+14155550101');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'PhoneNumber/14155550101/') && $request['app_id'] === '555');
});

it('blocks members without settings permission', function () {
    $role = Role::create(['name' => 'Rep '.uniqid(), 'description' => 'Rep', 'permission_type' => 'custom', 'permissions' => ['dashboard']]);
    $user = User::create(['name' => 'Rep', 'email' => 'rep-'.uniqid().'@example.test', 'password' => bcrypt('x'), 'role_id' => $role->id, 'status' => 1, 'view_permission' => 'individual']);
    fakePlivo();

    test()->actingAs($user, 'user')->postJson(route('admin.workspace.phone_numbers.buy'), ['number' => '+14155550101', 'confirm' => '1'])->assertStatus(401);
    Http::assertNothingSent();

    $user->delete();
    $role->delete();
});
