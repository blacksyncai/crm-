<?php

use Illuminate\Support\Facades\DB;

beforeEach(fn () => test()->maxConnection = (int) DB::table('workspace_connections')->max('id'));
afterEach(fn () => DB::table('workspace_connections')->whereIn('kind', ['mcp_token', 'blacksync_api_token'])->where('id', '>', test()->maxConnection)->delete());

it('shows the API page with base URLs and docs, and is linked from settings', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.api.index'))->assertOk()->assertSee('/api/v1')->assertSee('/api/blacksync/v1')->assertSee('Connect BlackSync')->assertSee('Zapier and other apps')->assertSee('AI tools (ChatGPT, Claude)')->assertSee('curl');
    $this->get(route('admin.workspace.mcp.index'))->assertOk()->assertSee(route('admin.workspace.api.index'), false);
});

it('creates a REST key shown once that works on the API, and revokes it', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->post(route('admin.workspace.api.store'), ['type' => 'rest', 'name' => 'Pest API page', 'access' => 'read'])->assertRedirect(route('admin.workspace.api.index'));
    $key = session('api_new_key')['key'];
    expect($key)->toStartWith('bsmcp_');
    auth()->guard('user')->logout();
    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$key])->assertOk()->assertJsonPath('scopes', ['read']);
    $id = DB::table('workspace_connections')->where('kind', 'mcp_token')->max('id');
    $this->flushSession();
    $this->actingAs(getDefaultAdmin(), 'user')->delete(route('admin.workspace.api.delete', ['rest', $id]))->assertRedirect();
    auth()->guard('user')->logout();
    $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$key])->assertUnauthorized();
});

it('creates a BlackSync app token that the blacksync.si API accepts', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->post(route('admin.workspace.api.store'), ['type' => 'blacksync', 'name' => 'Pest API page'])->assertRedirect();
    $key = session('api_new_key')['key'];
    expect($key)->toStartWith('bsc_');
    auth()->guard('user')->logout();
    $this->getJson('/api/blacksync/v1/me', ['Authorization' => 'Bearer '.$key])->assertOk();
});
