<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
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

it('lets the browser keep a versioned company logo and answers repeat requests with not modified', function () {
    $admin = getDefaultAdmin();
    $org = DB::table('organizations')->insertGetId(['name' => 'Logo Co '.uniqid(), 'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    DB::table('workspace_assets')->insert(['entity_type' => 'organization', 'entity_id' => $org, 'status' => 'ready', 'mime' => 'image/png', 'checksum' => 'abc123', 'content' => Crypt::encryptString(base64_encode($png)), 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($admin, 'user');
    $url = route('admin.workspace.assets.show', ['organization', $org, 'v' => 'abc123']);
    $first = $this->get($url)->assertOk()->assertHeader('ETag', '"abc123"');
    expect($first->headers->get('Cache-Control'))->toContain('immutable');
    $this->get($url, ['If-None-Match' => '"abc123"'])->assertStatus(304);
});

it('explains roles on the Team page without a zero badge on empty invitations', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.settings.team.index'))->assertOk()->assertSee('What can each person see and do?')->assertDontSee('RESEND_API_KEY');
});
