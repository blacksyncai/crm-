<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Workspace\Tenancy\Provisioner;
use Webkul\Workspace\Tenancy\Tenancy;
use Webkul\Workspace\Tenancy\TenantSession;

/*
 * These tests create real workspace databases, so they cannot run inside a transaction.
 * Every workspace they make is dropped again, with its rows in the central registry.
 */

function tenancyTestWorkspace(string $name = 'Pest Tenancy Co'): object
{
    $provisioner = app(Provisioner::class);
    $email = uniqid('owner-').'@tenancy.test';
    $tenant = $provisioner->register($name, $email, 'Pat Owner', ['company' => $name]);
    $provisioner->provision(app(Tenancy::class)->central()->table('workspace_tenants')->find($tenant->id));

    return app(Tenancy::class)->find($tenant->slug);
}

function tenancySession(object $tenant): array
{
    $tenancy = app(Tenancy::class);
    $userId = $tenancy->run($tenant, fn () => DB::table('users')->orderBy('id')->value('id'));

    return [TenantSession::KEY => $tenant->slug, Auth::guard('user')->getName() => $userId];
}

afterEach(function () {
    $tenancy = app(Tenancy::class);
    $tenancy->activateMain();
    $central = $tenancy->central();
    foreach ($central->table('workspace_tenants')->where('owner_email', 'like', '%@tenancy.test')->get() as $tenant) {
        $central->statement('DROP DATABASE IF EXISTS `'.$tenant->database.'`');
        $central->table('workspace_tenant_members')->where('tenant_id', $tenant->id)->delete();
        $central->table('workspace_tenants')->where('id', $tenant->id)->delete();
    }
});

it('gives each new business its own database with a 30 day trial', function () {
    $mainLeads = DB::table('leads')->count();
    $tenant = tenancyTestWorkspace();
    $tenancy = app(Tenancy::class);

    expect($tenant->status)->toBe('trialing')
        ->and($tenancy->usable($tenant))->toBeTrue()
        ->and($tenancy->trialDaysLeft($tenant))->toBeGreaterThanOrEqual(29);

    $tenancy->run($tenant, function () use ($tenant) {
        expect(DB::connection()->getDatabaseName())->toBe($tenant->database)
            ->and(DB::table('leads')->count())->toBe(0)
            ->and(DB::table('users')->value('email'))->toBe($tenant->owner_email);
    });

    expect(DB::connection()->getDatabaseName())->not->toBe($tenant->database)
        ->and(DB::table('leads')->count())->toBe($mainLeads);
});

it('keeps one email in one workspace', function () {
    $tenant = tenancyTestWorkspace();

    expect(fn () => app(Provisioner::class)->register('Other Co', $tenant->owner_email, 'Pat', []))
        ->toThrow(HttpException::class);
});

it('serves a signed-in member from their own workspace', function () {
    $tenant = tenancyTestWorkspace();

    $this->withSession(tenancySession($tenant))
        ->get(route('admin.workspace.subscription.index'))
        ->assertOk()
        ->assertSee('free trial', false);
});

it('sends a workspace whose trial ran out to the plan page', function () {
    $tenant = tenancyTestWorkspace();
    app(Tenancy::class)->central()->table('workspace_tenants')->where('id', $tenant->id)->update(['trial_ends_at' => now()->subDay(), 'billing_synced_at' => now()]);

    $this->withSession(tenancySession($tenant))
        ->get(route('admin.workspace.inbox.index'))
        ->assertRedirect(route('admin.workspace.subscription.index'));
});

it('signs out a session whose workspace was suspended', function () {
    $tenant = tenancyTestWorkspace();
    app(Tenancy::class)->central()->table('workspace_tenants')->where('id', $tenant->id)->update(['status' => 'suspended']);

    $this->withSession(tenancySession($tenant))
        ->get(route('admin.workspace.inbox.index'))
        ->assertRedirect(route('admin.session.create'));
});

it('gives each workspace its own MCP address', function () {
    $tenant = tenancyTestWorkspace();

    $this->postJson('/t/'.$tenant->slug.'/mcp', [])->assertUnauthorized();
    $this->postJson('/t/no-such-workspace/mcp', [])->assertNotFound();
    $this->getJson('/.well-known/oauth-protected-resource/t/'.$tenant->slug.'/mcp')
        ->assertOk()
        ->assertJsonPath('resource', url('/t/'.$tenant->slug.'/mcp'))
        ->assertJsonPath('authorization_servers.0', url('/t/'.$tenant->slug));
});

it('keeps the workspace list to the main CRM', function () {
    $tenant = tenancyTestWorkspace();

    $this->withSession(tenancySession($tenant))
        ->get(route('admin.workspace.tenants.index'))
        ->assertNotFound();
});
