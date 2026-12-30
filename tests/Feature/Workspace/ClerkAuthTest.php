<?php

use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\User\Models\User;
use Webkul\Workspace\Http\Middleware\ResumeMcpApproval;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\Invitation;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Services\ClerkAuth;
use Webkul\Workspace\Tenancy\ProvisionTenant;
use Webkul\Workspace\Tenancy\Tenancy;

uses(DatabaseTransactions::class);
beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
    Cache::flush();
    Http::preventStrayRequests();
});

function clerkFixture(string $email, array $extraClaims = [], string $verified = 'verified', string $sessionStatus = 'active'): string
{
    config(['app.url' => 'https://crm.example.test', 'workspace.clerk.publishable_key' => 'pk_test_'.base64_encode('test.clerk.accounts.dev$'), 'workspace.clerk.secret_key' => 'sk_test_testsecret']);
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    $details = openssl_pkey_get_details($key);
    Cache::forget('workspace-clerk-jwks:'.hash('sha256', 'https://test.clerk.accounts.dev'));
    $jwk = ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'test-key', 'n' => JWT::urlsafeB64Encode($details['rsa']['n']), 'e' => JWT::urlsafeB64Encode($details['rsa']['e'])];
    Http::fake([
        'https://test.clerk.accounts.dev/.well-known/jwks.json' => Http::response(['keys' => [$jwk]]),
        'https://api.clerk.com/v1/sessions/sess_Test' => Http::response(['id' => 'sess_Test', 'user_id' => 'user_Test', 'status' => $sessionStatus]),
        'https://api.clerk.com/v1/users/user_Test' => Http::response(['id' => 'user_Test', 'first_name' => 'Clerk', 'last_name' => 'Member', 'primary_email_address_id' => 'email_Test', 'email_addresses' => [['id' => 'email_Test', 'email_address' => $email, 'verification' => ['status' => $verified]]]]),
    ]);

    return JWT::encode(array_merge(['iss' => 'https://test.clerk.accounts.dev', 'azp' => 'https://crm.example.test', 'sub' => 'user_Test', 'sid' => 'sess_Test', 'iat' => time() - 1, 'nbf' => time() - 1, 'exp' => time() + 60], $extraClaims), $pem, 'RS256', 'test-key');
}

it('links a verified Clerk identity without changing the existing member or their role', function () {
    $user = getDefaultAdmin();
    $role = $user->role_id;
    $id = $user->id;
    $token = clerkFixture($user->email);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertOk();
    test()->assertAuthenticatedAs($user, 'user');
    expect(DB::table('workspace_clerk_identities')->where('user_id', $id)->value('clerk_user_id'))->toBe('user_Test');
    expect($user->fresh()->role_id)->toBe($role);
});

it('denies a token minted for a different application origin', function () {
    $token = clerkFixture(getDefaultAdmin()->email, ['azp' => 'https://attacker.example']);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertUnauthorized();
    expect(DB::table('workspace_clerk_identities')->count())->toBe(0);
});

it('denies an expired Clerk token', function () {
    $token = clerkFixture(getDefaultAdmin()->email, ['exp' => time() - 60]);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertUnauthorized();
});

it('rejects unverified email and starts a trial workspace for new sign-ups', function () {
    $central = app(Tenancy::class)->central();
    $central->table('workspace_tenants')->whereIn('id', $central->table('workspace_tenant_members')->where('email', 'outsider@example.test')->pluck('tenant_id'))->delete();
    $central->table('workspace_tenant_members')->where('email', 'outsider@example.test')->delete();
    $token = clerkFixture(getDefaultAdmin()->email, [], 'unverified');
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertForbidden();
    Http::swap(new Factory);
    Cache::flush();
    $token = clerkFixture('outsider@example.test');
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])
        ->assertOk()->assertJsonPath('url', route('admin.workspace.onboarding.show'));

    $pending = User::where('email', 'outsider@example.test')->first();
    expect($pending->status)->toBe(0)
        ->and($pending->role->name)->toBe('Pending access')
        ->and($pending->role->permission_type)->toBe('custom')
        ->and($pending->role->permissions)->toBe([])
        ->and(auth()->guard('user')->check())->toBeFalse()
        ->and(DB::table('notifications')->where('user_id', getDefaultAdmin()->id)->where('action', 'signup_requested')->where('description', 'like', '%outsider@example.test%')->exists())->toBeTrue();

    // Trying again before approval still waits; once an admin activates them they are in.
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertOk()->assertJsonPath('url', route('admin.workspace.onboarding.show'));
    test()->get(route('admin.workspace.onboarding.show'))->assertOk()->assertSee('30-day free trial');
    Bus::fake([ProvisionTenant::class]);
    test()->post(route('admin.workspace.onboarding.save'), ['business_name' => 'Separate Mortgage Co', 'industry' => 'mortgage', 'team_size' => '2-5', 'goal' => 'inbound'])->assertRedirect(route('admin.workspace.onboarding.setup'));
    $workspace = app(Tenancy::class)->forEmail('outsider@example.test');
    expect($workspace->name)->toBe('Separate Mortgage Co')->and($workspace->status)->toBe('provisioning');
    Bus::assertDispatched(ProvisionTenant::class, fn ($job) => $job->tenantId === $workspace->id);
    expect(json_decode($workspace->data, true)['onboarding']['industry'])->toBe('mortgage');
    expect(auth()->guard('user')->check())->toBeFalse();
    test()->get(route('admin.workspace.leads.index'))->assertRedirect();
    Record::where('kind', 'onboarding')->where('user_id', $pending->id)->delete();
    $pending->update(['status' => 1]);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertOk();

    DB::table('notifications')->where('action', 'signup_requested')->where('description', 'like', '%outsider@example.test%')->delete();
    DB::table('workspace_clerk_identities')->where('user_id', $pending->id)->delete();
    $pending->delete();
    app(Tenancy::class)->central()->table('workspace_tenant_members')->where('tenant_id', $workspace->id)->delete();
    app(Tenancy::class)->central()->table('workspace_tenants')->where('id', $workspace->id)->delete();
});

it('accepts an invitation with exactly its assigned permissions', function () {
    $admin = getDefaultAdmin();
    $email = uniqid().'@example.test';
    $invite = Invitation::create(['email' => $email, 'role_id' => $admin->role_id, 'view_permission' => 'individual', 'token' => hash('sha256', 'test-invite'), 'invited_by' => $admin->id, 'expires_at' => now()->addDay()]);
    $token = clerkFixture($email);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertOk();
    $user = User::where('email', $email)->firstOrFail();
    expect($user->view_permission)->toBe('individual');
    expect($invite->fresh()->accepted_at)->not->toBeNull();
});

it('does not allow a deactivated CRM account to sign in through Clerk', function () {
    $user = getDefaultAdmin();
    $user->update(['status' => 0]);
    $token = clerkFixture($user->email);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertForbidden();
});

it('logs out an expired provider session while leaving the existing login available', function () {
    $user = getDefaultAdmin();
    clerkFixture($user->email);
    Http::swap(new Factory);
    Http::fake(['https://api.clerk.com/v1/sessions/sess_Test' => Http::response(['status' => 'revoked', 'user_id' => 'user_Test'])]);
    test()->actingAs($user, 'user')->withSession(['clerk.session_id' => 'sess_Test', 'clerk.subject' => 'user_Test'])->getJson(route('admin.workspace.inbox.index'))->assertUnauthorized();
    test()->assertGuest('user');
});

it('keeps Clerk secrets out of account settings and login markup', function () {
    $user = getDefaultAdmin();
    clerkFixture($user->email);
    test()->actingAs($user, 'user')->get(route('admin.workspace.clerk.settings'))->assertOk()->assertDontSee('sk_test_testsecret');
    test()->get(route('admin.workspace.clerk.login'))->assertOk()->assertDontSee('sk_test_testsecret');
});

it('saves Clerk settings encrypted and rejects a malformed instance address', function () {
    $user = getDefaultAdmin();
    test()->actingAs($user, 'user')->putJson(route('admin.workspace.providers.update', 'clerk'), ['publishable_key' => 'pk_test_'.base64_encode('test.clerk.accounts.dev$'), 'secret_key' => 'sk_test_setupsecret'])->assertOk();
    $connection = Connection::where('kind', 'settings')->where('provider', 'clerk')->firstOrFail();
    expect($connection->getRawOriginal('credentials'))->not->toContain('sk_test_setupsecret');
    test()->putJson(route('admin.workspace.providers.update', 'clerk'), ['publishable_key' => 'pk_test_'.base64_encode('https://evil.example/path$')])->assertUnprocessable();
});

it('revokes the provider session through the existing CRM sign out route', function () {
    $user = getDefaultAdmin();
    clerkFixture($user->email);
    Http::fake(['https://api.clerk.com/v1/sessions/sess_Test/revoke' => Http::response(['id' => 'sess_Test', 'status' => 'revoked'])]);
    test()->actingAs($user, 'user')->withSession(['clerk.session_id' => 'sess_Test', 'clerk.subject' => 'user_Test'])->delete(route('admin.session.destroy'))->assertOk()->assertSee('Signing out');
    test()->assertGuest('user');
    Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/sessions/sess_Test/revoke'));
});

it('resumes ChatGPT or Claude approval after signing in with Clerk', function () {
    $user = getDefaultAdmin();
    $token = clerkFixture($user->email);
    $url = route('admin.workspace.mcp.authorize').'?client_id=test-client&response_type=code';
    test()->withSession([ResumeMcpApproval::KEY => $url])->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertOk()->assertJson(['url' => $url]);
});

function clerkMigrationLink($user, string $issuer = 'https://old.clerk.accounts.dev', string $subject = 'user_Old'): void
{
    DB::table('workspace_clerk_identities')->insert(['user_id' => $user->id, 'issuer' => $issuer, 'clerk_user_id' => $subject, 'created_at' => now(), 'updated_at' => now()]);
}

function clerkMigrationWindow(): void
{
    config(['workspace.clerk.migration_from' => 'https://old.clerk.accounts.dev', 'workspace.clerk.migration_to' => 'https://test.clerk.accounts.dev', 'workspace.clerk.migration_until' => now()->addDay()->toIso8601String()]);
}

it('migrates a verified matching email without deleting the old identity or changing CRM permissions', function () {
    $user = getDefaultAdmin();
    $original = $user->getAttributes();
    clerkMigrationLink($user);
    clerkMigrationWindow();
    $token = clerkFixture(strtoupper($user->email));
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertOk();
    test()->assertAuthenticatedAs($user, 'user');
    expect($user->fresh()->only(['id', 'email', 'role_id', 'view_permission', 'password', 'status']))->toEqual(array_intersect_key($original, array_flip(['id', 'email', 'role_id', 'view_permission', 'password', 'status'])));
    expect(DB::table('workspace_clerk_identities')->where('user_id', $user->id)->count())->toBe(2);
    expect(DB::table('workspace_clerk_identities')->where('clerk_user_id', 'user_Old')->value('issuer'))->toBe('https://old.clerk.accounts.dev');
    // Subsequent sign-ins remain valid even after the transfer window expires.
    config(['workspace.clerk.migration_until' => now()->subDay()->toIso8601String()]);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertOk();
    expect(DB::table('workspace_clerk_identities')->where('user_id', $user->id)->count())->toBe(2);
});

it('denies a different subject in the same app even during an approved migration', function () {
    $user = getDefaultAdmin();
    clerkMigrationLink($user, 'https://test.clerk.accounts.dev');
    clerkMigrationWindow();
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => clerkFixture($user->email)])->assertForbidden();
    expect(DB::table('workspace_clerk_identities')->where('user_id', $user->id)->count())->toBe(1);
});

it('denies a switch without an exact unexpired source and target authorization', function (string $case) {
    $user = getDefaultAdmin();
    clerkMigrationLink($user);
    clerkMigrationWindow();
    config(match ($case) {
        'expired' => ['workspace.clerk.migration_until' => now()->subMinute()->toIso8601String()],
        'wrong target' => ['workspace.clerk.migration_to' => 'https://other.clerk.accounts.dev'],
        'wrong source' => ['workspace.clerk.migration_from' => 'https://other.clerk.accounts.dev'],
        default => ['workspace.clerk.migration_until' => null],
    });
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => clerkFixture($user->email)])->assertForbidden();
    expect(DB::table('workspace_clerk_identities')->where('user_id', $user->id)->count())->toBe(1);
})->with(['expired', 'wrong target', 'wrong source', 'missing window']);

it('does not transfer unverified or deactivated accounts', function (bool $disabled) {
    $user = getDefaultAdmin();
    clerkMigrationLink($user);
    clerkMigrationWindow();
    if ($disabled) {
        $user->update(['status' => 0]);
    }
    $token = clerkFixture($user->email, [], $disabled ? 'verified' : 'unverified');
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertForbidden();
    expect(DB::table('workspace_clerk_identities')->where('user_id', $user->id)->count())->toBe(1);
})->with([true, false]);

it('isolates cached provider sessions by subject and Clerk issuer', function () {
    $clerk = app(ClerkAuth::class);
    clerkFixture(getDefaultAdmin()->email);
    expect($clerk->sessionActive('sess_Test', 'user_Test'))->toBeTrue();
    expect($clerk->sessionActive('sess_Test', 'user_Other'))->toBeFalse();
    config(['workspace.clerk.publishable_key' => 'pk_test_'.base64_encode('new.clerk.accounts.dev$')]);
    Http::swap(new Factory);
    Http::fake(['https://api.clerk.com/v1/sessions/sess_Test' => Http::response(['status' => 'revoked', 'user_id' => 'user_Test'])]);
    expect($clerk->sessionActive('sess_Test', 'user_Test'))->toBeFalse();
});

it('requires fresh Clerk authentication after an instance switch without blocking password login', function () {
    $user = getDefaultAdmin();
    clerkFixture($user->email);
    clerkMigrationWindow();
    test()->actingAs($user, 'user')->withSession(['clerk.session_id' => 'sess_Test', 'clerk.subject' => 'user_Test', 'clerk.issuer' => 'https://old.clerk.accounts.dev'])->getJson(route('admin.workspace.inbox.index'))->assertUnauthorized();
    test()->assertGuest('user');
    Http::assertNothingSent();
    test()->get(route('admin.session.create'))->assertOk();
});

it('rejects pending provider sessions with an actionable setup message and no CRM access', function () {
    $token = clerkFixture(getDefaultAdmin()->email, [], 'verified', 'pending');
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertUnauthorized()->assertJson(['reason' => 'setup_required']);
    test()->assertGuest('user');
    expect(DB::table('workspace_clerk_identities')->count())->toBe(0);
});

it('accepts a fresh sign-up token when Clerk\'s clock runs a few seconds ahead of the server', function () {
    $user = getDefaultAdmin();
    $token = clerkFixture($user->email, ['iat' => time() + 3, 'nbf' => time() + 3]);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertOk();
    test()->assertAuthenticatedAs($user, 'user');
});

it('still rejects a token issued well in the future', function () {
    $token = clerkFixture(getDefaultAdmin()->email, ['iat' => time() + 600, 'nbf' => time() + 600]);
    test()->postJson(route('admin.workspace.clerk.exchange'), ['token' => $token])->assertUnauthorized();
});

it('offers Continue with Google on the invite and login pages, never the vendor name', function () {
    config(['app.url' => 'https://crm.example.test', 'workspace.clerk.publishable_key' => 'pk_test_'.base64_encode('test.clerk.accounts.dev$'), 'workspace.clerk.secret_key' => 'sk_test_testsecret']);
    $admin = getDefaultAdmin();
    Invitation::create(['email' => 'google-join@example.invalid', 'role_id' => $admin->role_id, 'view_permission' => 'individual', 'token' => hash('sha256', 'google-join-token-0123456789'), 'invited_by' => $admin->id, 'expires_at' => now()->addDay()]);

    $join = $this->get(route('admin.workspace.join.show', ['token' => 'google-join-token-0123456789']))->assertOk()->getContent();
    expect($join)->toContain('Continue with Google')->toContain('or set a password')->not->toContain('Clerk')->not->toContain('migration');

    auth()->guard('user')->logout();
    $login = $this->get(route('admin.session.create'))->assertOk()->getContent();
    expect($login)->toContain('Continue with Google')->not->toContain('Continue with Clerk');
});
