<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

it('lists every tool with a plain status in one place', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.hub.index'))->assertOk()
        ->assertSee('Integrations')->assertSee('BlackSync AI')->assertSee('Gmail or Outlook')->assertSee('Calendar')
        ->assertSee('Website forms')->assertSee('Other CRMs')->assertSee('Zapier and other apps')->assertSee('ChatGPT and Claude')
        ->assertSee('connected');
});

it('shows a mailbox as connected once it is', function () {
    $admin = getDefaultAdmin();
    DB::table('workspace_connections')->insert(['kind' => 'mailbox', 'provider' => 'google', 'address' => 'hub-'.uniqid().'@example.com', 'user_id' => $admin->id, 'status' => 'connected', 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($admin, 'user');
    $html = $this->get(route('admin.workspace.hub.index'))->assertOk()->getContent();
    expect($html)->toMatch('/data-hub="email"[\s\S]*?mailbox(es)? connected/');
});

it('puts Integrations at the top of the settings menu', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.settings.general'))->assertOk()
        ->assertSee(route('admin.workspace.hub.index'), false)->assertSee('Import from another CRM')->assertDontSee('Mistral is connected');
});
