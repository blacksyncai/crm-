<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Webkul\Workspace\Jobs\SyncMailbox;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Services\Connections;
use Webkul\Workspace\Tenancy\Provisioner;
use Webkul\Workspace\Tenancy\Tenancy;
use Webkul\Workspace\Tenancy\TenantSession;

it('connects Gmail inside a newly provisioned business without adding it to the main CRM', function () {
    Queue::fake();
    Http::preventStrayRequests();
    config(['workspace.mailboxes.google' => ['client_id' => null, 'client_secret' => null]]);
    $originalSettings = Connection::where('kind', 'settings')->where('provider', 'google')->whereNull('user_id')->first();
    $originalCredentials = $originalSettings?->credentials;
    app(Connections::class)->saveSettings('google', ['client_id' => 'platform-client', 'client_secret' => 'platform-secret']);
    $tenancy = app(Tenancy::class);
    $provisioner = app(Provisioner::class);
    $tenant = $provisioner->register('Gmail Signup Review', uniqid().'@gmail-tenant.test', 'New Owner');
    $mainCount = $tenancy->central()->table('workspace_connections')->where('kind', 'mailbox')->count();
    try {
        $tenant = $provisioner->provision($tenant);
        $userId = $tenancy->run($tenant, fn () => DB::table('users')->value('id'));
        Auth::forgetGuards();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake', 'refresh_token' => 'fake', 'scope' => 'https://www.googleapis.com/auth/gmail.modify', 'expires_in' => 3600]), 'www.googleapis.com/oauth2/v2/userinfo' => Http::response(['email' => 'private-new-workspace@example.test'])]);
        test()->withSession([TenantSession::KEY => $tenant->slug, Auth::guard('user')->getName() => $userId, 'workspace.mail.oauth.google' => ['state' => 'tenant-state', 'verifier' => 'test', 'user_id' => $userId, 'expires' => time() + 600, 'tenant' => $tenant->slug, 'kind' => 'mailbox']])->get(route('admin.workspace.mailboxes.callback', ['provider' => 'google', 'code' => 'fake', 'state' => 'tenant-state']))->assertRedirect(route('admin.workspace.inbox.index', ['account' => 1]));
        expect($tenancy->central()->table('workspace_connections')->where('kind', 'mailbox')->count())->toBe($mainCount);
        $tenancy->run($tenant, function () use ($userId) {
            $account = Connection::where('kind', 'mailbox')->firstOrFail();
            expect($account->user_id)->toBe($userId)->and($account->address)->toBe('private-new-workspace@example.test');
        });
        Queue::assertPushed(SyncMailbox::class);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth2.googleapis.com/token') && $request['client_id'] === 'platform-client');
    } finally {
        $tenancy->activateMain();
        $saved = Connection::where('kind', 'settings')->where('provider', 'google')->whereNull('user_id')->first();
        if ($originalSettings) {
            $saved->update(['credentials' => $originalCredentials]);
        } else {
            $saved?->delete();
        }
        if (preg_match('/^ws_[a-z0-9_]{3,60}$/D', $tenant->database)) {
            $tenancy->central()->statement('DROP DATABASE IF EXISTS `'.$tenant->database.'`');
        }
        $tenancy->central()->table('workspace_tenant_members')->where('tenant_id', $tenant->id)->delete();
        $tenancy->central()->table('workspace_tenants')->where('id', $tenant->id)->delete();
    }
});
