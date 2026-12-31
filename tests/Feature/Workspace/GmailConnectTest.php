<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Webkul\Email\Models\Email;
use Webkul\Workspace\Http\Controllers\CommunicationCenterController;
use Webkul\Workspace\Jobs\RefreshMailText;
use Webkul\Workspace\Jobs\SyncMailbox;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\MailLink;
use Webkul\Workspace\Platform\Gmail;
use Webkul\Workspace\Tenancy\Tenancy;

uses(DatabaseTransactions::class);
beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    test()->actingAs(getDefaultAdmin(), 'user');
    config(['workspace.mailboxes.google' => ['client_id' => 'test-google-client', 'client_secret' => 'test-google-secret']]);
});
function pendingGoogle(): array
{
    return ['state' => 'test-state', 'verifier' => 'test-verifier', 'user_id' => getDefaultAdmin()->id, 'expires' => time() + 600, 'tenant' => Tenancy::MAIN, 'kind' => 'mailbox'];
}

it('finishes Gmail authorization once and returns directly to the connected inbox', function () {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access', 'refresh_token' => 'fake-refresh', 'expires_in' => 3600, 'scope' => 'openid email https://www.googleapis.com/auth/gmail.modify']), 'www.googleapis.com/oauth2/v2/userinfo' => Http::response(['email' => 'new-owner@example.test'])]);
    test()->withSession(['workspace.mail.oauth.google' => pendingGoogle()])->get(route('admin.workspace.mailboxes.callback', ['provider' => 'google', 'state' => 'test-state', 'code' => 'test-code']))->assertRedirect(route('admin.workspace.inbox.index', ['account' => Connection::where('address', 'new-owner@example.test')->value('id')]));
    $account = Connection::where('address', 'new-owner@example.test')->firstOrFail();
    expect($account->user_id)->toBe(getDefaultAdmin()->id)->and($account->data['history_import'])->toBe('all');
    Queue::assertPushed(SyncMailbox::class, fn ($job) => $job->accountId === $account->id && $job->queue === 'mail-history');
    test()->get(route('admin.workspace.mailboxes.callback', ['provider' => 'google', 'state' => 'test-state', 'code' => 'test-code']))->assertRedirect(route('admin.workspace.mailboxes.index'))->assertSessionHas('error');
    Http::assertSentCount(2);
});

it('does not confuse Google login with Gmail consent', function () {
    $before = Connection::where('kind', 'mailbox')->count();
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake', 'scope' => 'openid email profile'])]);
    test()->withSession(['workspace.mail.oauth.google' => pendingGoogle()])->get(route('admin.workspace.mailboxes.callback', ['provider' => 'google', 'state' => 'test-state', 'code' => 'fake']))->assertRedirect(route('admin.workspace.mailboxes.index'))->assertSessionHas('error');
    expect(Connection::where('kind', 'mailbox')->count())->toBe($before);
    Queue::assertNothingPushed();
});

it('rejects OAuth state from another workspace before contacting Google', function () {
    test()->withSession(['workspace.mail.oauth.google' => array_merge(pendingGoogle(), ['tenant' => 'other-business'])])->get(route('admin.workspace.mailboxes.callback', ['provider' => 'google', 'state' => 'test-state', 'code' => 'fake']))->assertRedirect(route('admin.workspace.mailboxes.index'))->assertSessionHas('error');
    Http::assertNothingSent();
});

it('refreshes an old flattened message privately and retains HTML link destinations', function () {
    $account = Connection::create(['kind' => 'mailbox', 'provider' => 'google', 'user_id' => getDefaultAdmin()->id, 'address' => 'rep@refresh.test', 'status' => 'connected', 'credentials' => ['access_token' => 'fake', 'expires_at' => time() + 3600], 'data' => []]);
    $html = '<table><tr><td>Name</td><td>Christopher</td></tr></table><p><a href="https://example.test/account">Open account</a></p>';
    $message = ['id' => 'old-message', 'threadId' => 'old-thread', 'internalDate' => '1609459200000', 'labelIds' => ['INBOX'], 'payload' => ['mimeType' => 'text/html', 'headers' => [['name' => 'From', 'value' => 'buyer@example.test'], ['name' => 'Subject', 'value' => 'Formatted signup']], 'body' => ['data' => rtrim(strtr(base64_encode($html), '+/', '-_'), '=')]]];
    app(Gmail::class)->persist($account, $message);
    $link = MailLink::where('connection_id', $account->id)->firstOrFail();
    $link->update(['metadata' => ['format_refresh_pending' => true]]);
    Http::fake(['gmail.googleapis.com/gmail/v1/users/me/messages/old-message*' => Http::response($message)]);
    (new RefreshMailText($link->id))->handle();
    expect($link->fresh()->metadata['body_version'])->toBe(2)->and($link->fresh()->metadata['format_refresh_pending'])->toBeFalse();
    $body = Email::findOrFail($link->email_id)->reply;
    expect(CommunicationCenterController::plain($body))->toContain("Name Christopher\n", 'https://example.test/account');
});
