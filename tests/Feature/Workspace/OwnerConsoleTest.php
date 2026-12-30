<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Webkul\Workspace\Tenancy\OwnerController;
use Webkul\Workspace\Tenancy\Provisioner;
use Webkul\Workspace\Tenancy\ProvisionTenant;
use Webkul\Workspace\Tenancy\Tenancy;
use Webkul\Workspace\Tenancy\TenantSession;

/* The default admin stands in for Hamza: only listed owner emails may open the console. */
beforeEach(fn () => config(['workspace.owner_emails' => [mb_strtolower(getDefaultAdmin()->email)]]));

/* Creates real workspace databases (no transaction); every one is dropped again. */
afterEach(function () {
    $tenancy = app(Tenancy::class);
    $tenancy->activateMain();
    $central = $tenancy->central();
    foreach ($central->table('workspace_tenants')->where('owner_email', 'like', '%@owner.test')->get() as $tenant) {
        $central->statement('DROP DATABASE IF EXISTS `'.$tenant->database.'`');
        $central->table('workspace_tenant_members')->where('tenant_id', $tenant->id)->delete();
        $central->table('workspace_tenants')->where('id', $tenant->id)->delete();
    }
});

it('lets the main admin create a workspace with its own type of pipeline, sending nothing', function () {
    Queue::fake();
    Mail::fake();
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get('/owner')->assertRedirect(route('admin.workspace.owner'));
    $this->get(route('admin.workspace.owner'))->assertOk()->assertSee('Admin');
    $email = uniqid('qawi-').'@owner.test';
    $this->post(route('admin.workspace.owner.store'), ['business_name' => 'Owner Test Wholesale', 'owner_email' => $email, 'owner_name' => 'Q Test', 'industry' => 'wholesaling'])->assertRedirect();
    Queue::assertPushed(ProvisionTenant::class);
    Mail::assertNothingSent();
    $tenant = app(Tenancy::class)->central()->table('workspace_tenants')->where('owner_email', $email)->first();
    app(Provisioner::class)->provision($tenant);
    $pipelines = app(Tenancy::class)->run(app(Tenancy::class)->find($tenant->slug), fn () => DB::table('lead_pipelines')->where('is_default', 1)->pluck('name')->all());
    $stages = app(Tenancy::class)->run(app(Tenancy::class)->find($tenant->slug), fn () => DB::table('lead_pipeline_stages as s')->join('lead_pipelines as p', 'p.id', '=', 's.lead_pipeline_id')->where('p.is_default', 1)->orderBy('s.sort_order')->pluck('s.name')->all());
    expect($pipelines)->toBe(['Real Estate Wholesaling Pipeline'])->and($stages[0])->toBe('New seller lead')
        ->and(app(Tenancy::class)->run(app(Tenancy::class)->find($tenant->slug), fn () => DB::table('lead_pipelines')->whereIn('name', ['SMB Sales', 'Inbound / Front Desk AI'])->count()))->toBe(0);
});

it('opens a workspace as its owner and comes back, and hides the console from everyone else', function () {
    $admin = getDefaultAdmin();
    $provisioner = app(Provisioner::class);
    $tenant = $provisioner->register('Owner Visit Co', uniqid('visit-').'@owner.test', 'V Owner', ['onboarding' => ['industry' => 'general-sales']]);
    $provisioner->provision(app(Tenancy::class)->central()->table('workspace_tenants')->find($tenant->id));

    $this->actingAs($admin, 'user')->post(route('admin.workspace.owner.enter', $tenant->id))->assertRedirect(route('admin.dashboard.index'));
    expect(session(TenantSession::KEY))->toBe($tenant->slug)->and(session(OwnerController::RETURN_KEY)['user_id'])->toBe($admin->id);
    // Inside the workspace the console isn't there, and the way back is.
    $this->get(route('admin.workspace.owner'))->assertNotFound();
    $this->get(route('admin.workspace.tasks.index'))->assertOk()->assertSee('Back to BlackSync');

    $this->post(route('admin.workspace.owner.leave'))->assertRedirect(route('admin.workspace.owner'));
    expect(session(TenantSession::KEY))->toBe(Tenancy::MAIN)->and(auth()->guard('user')->id())->toBe($admin->id)->and(session(OwnerController::RETURN_KEY))->toBeNull();
});

it('shows each workspace its own pipelines on Home, not BlackSync\'s', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $html = $this->get(route('admin.dashboard.index'))->assertOk()->getContent();
    expect($html)->not->toContain('?pipeline=3\'}>Inbound / Front Desk AI');
    $built = file_get_contents(glob(public_path('build/assets/dashboard-*.js'))[0] ?? '');
    expect($built)->not->toContain('Inbound / Front Desk AI')->not->toContain('SMB Sales');
});

it('makes an invite link for a workspace without emailing it', function () {
    Mail::fake();
    $provisioner = app(Provisioner::class);
    $tenant = $provisioner->register('Owner Invite Co', uniqid('inv-').'@owner.test', 'I Owner', ['onboarding' => ['industry' => 'wholesaling']]);
    $provisioner->provision(app(Tenancy::class)->central()->table('workspace_tenants')->find($tenant->id));
    $this->actingAs(getDefaultAdmin(), 'user');

    $this->post(route('admin.workspace.owner.invite', $tenant->id), ['email' => 'partner@owner.test', 'role' => 'member'])->assertRedirect(route('admin.workspace.owner'))
        ->assertSessionHas('invite_link', fn ($l) => str_contains($l['url'], '/join/') && str_contains($l['url'], 'ws='.$tenant->slug));
    Mail::assertNothingSent();
    expect(app(Tenancy::class)->run(app(Tenancy::class)->find($tenant->slug), fn () => DB::table('workspace_invitations')->where('email', 'partner@owner.test')->count()))->toBe(1)
        ->and(DB::table('workspace_invitations')->where('email', 'partner@owner.test')->count())->toBe(0);

    // The owner already has an account there: they just sign in.
    $this->post(route('admin.workspace.owner.invite', $tenant->id), ['email' => $tenant->owner_email, 'role' => 'admin'])->assertSessionHas('success', fn ($m) => str_contains($m, 'already has access'));
});

it('shows only listed owners the Admin console, even other full admins', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.owner'))->assertOk();
    config(['workspace.owner_emails' => ['hamza@blacksync.ai']]);
    $this->get(route('admin.workspace.owner'))->assertNotFound();
    $this->get(route('admin.workspace.owner.show', 1))->assertNotFound();
    expect($this->get(route('admin.workspace.tasks.index'))->getContent())->not->toContain(route('admin.workspace.owner'));
});

it('lets the owner read an account\'s team, contacts and deals and find a contact across accounts, changing nothing', function () {
    Mail::fake();
    $this->actingAs(getDefaultAdmin(), 'user');
    $provisioner = app(Provisioner::class);
    $tenant = $provisioner->register('Owner Read Co', uniqid('read-').'@owner.test', 'R Owner', ['onboarding' => ['industry' => 'general-sales']]);
    $provisioner->provision(app(Tenancy::class)->central()->table('workspace_tenants')->find($tenant->id));
    $tenancy = app(Tenancy::class);
    $tenancy->run($tenancy->find($tenant->slug), function () {
        $org = DB::table('organizations')->insertGetId(['name' => 'Zebracorn Roofing', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('persons')->insert(['name' => 'Quillon Testperson', 'emails' => json_encode([['value' => 'quillon@zebracorn.test', 'label' => 'work']]),
            'contact_numbers' => json_encode([['value' => '+15550001111', 'label' => 'work']]), 'organization_id' => $org, 'created_at' => now(), 'updated_at' => now()]);
    });
    $before = $tenancy->run($tenancy->find($tenant->slug), fn () => [DB::table('persons')->count(), DB::table('users')->count()]);

    $this->get(route('admin.workspace.owner'))->assertOk()->assertSee(route('admin.workspace.owner.show', $tenant->id), false);
    $this->get(route('admin.workspace.owner.show', $tenant->id))->assertOk()->assertSee('Owner Read Co')->assertSee('Pipelines')->assertSee('Open to set it up');
    $this->get(route('admin.workspace.owner.show', ['id' => $tenant->id, 'tab' => 'team']))->assertOk()->assertSee($tenant->owner_email);
    $this->get(route('admin.workspace.owner.show', ['id' => $tenant->id, 'tab' => 'contacts', 'q' => 'quillon']))->assertOk()
        ->assertSee('Quillon Testperson')->assertSee('Zebracorn Roofing')->assertSee('quillon@zebracorn.test')->assertSee('+15550001111');
    $this->get(route('admin.workspace.owner.show', ['id' => $tenant->id, 'tab' => 'contacts', 'q' => 'nobody-here']))->assertOk()->assertDontSee('Quillon Testperson');
    $this->get(route('admin.workspace.owner.show', ['id' => $tenant->id, 'tab' => 'deals']))->assertOk();
    $this->get(route('admin.workspace.owner.show', ['id' => $tenant->id, 'tab' => 'activity']))->assertOk();
    $this->get(route('admin.workspace.owner', ['q' => 'zebracorn']))->assertOk()->assertSee('Owner Read Co')->assertSee('Quillon Testperson');

    expect($tenancy->run($tenancy->find($tenant->slug), fn () => [DB::table('persons')->count(), DB::table('users')->count()]))->toBe($before)
        ->and($tenancy->isMain())->toBeTrue();
    Mail::assertNothingSent();
});
