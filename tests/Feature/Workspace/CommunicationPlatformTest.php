<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Webkul\Workspace\Platform\Gmail;
use Webkul\Workspace\Platform\GoogleCalendar;
use Webkul\Workspace\Platform\NativeAuthException;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\MailLinkRepository;

uses(DatabaseTransactions::class);

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
});

function communicationAccount(string $kind = 'mailbox')
{
    return app(ConnectionRepository::class)->create(['kind' => $kind, 'provider' => 'google', 'user_id' => getDefaultAdmin()->id, 'address' => uniqid('rep').'@example.test', 'credentials' => ['access_token' => 'test-only-token', 'expires_at' => time() + 3600], 'status' => 'unverified', 'data' => []]);
}

it('requires explicit send confirmation and deduplicates Gmail draft submission', function () {
    $account = communicationAccount();
    $data = ['account_id' => $account->id, 'request_id' => (string) Str::uuid(), 'to' => 'prospect@example.test', 'subject' => 'Review this', 'body' => 'A proposed reply', 'format' => 'plain', 'action' => 'send'];
    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.mail.compose'), $data)->assertUnprocessable();
    Http::assertNothingSent();
    Http::fake(['https://gmail.googleapis.com/gmail/v1/users/me/drafts' => Http::response(['id' => 'draft-1', 'message' => ['id' => 'message-1', 'threadId' => 'thread-1']])]);
    $data['action'] = 'draft';
    test()->post(route('admin.workspace.mail.compose'), $data)->assertSessionHasNoErrors()->assertRedirect();
    test()->postJson(route('admin.workspace.mail.compose'), $data)->assertConflict();
    Http::assertSentCount(1);
});

it('keeps Gmail conversation and attachment metadata while rendering email as inert text', function () {
    $account = communicationAccount();
    $body = '<script>window.compromised=true</script><p>Review the agreement</p>';
    app(Gmail::class)->persist($account, ['id' => 'message-private', 'threadId' => 'thread-private', 'labelIds' => ['INBOX', 'UNREAD'], 'payload' => ['mimeType' => 'text/html', 'headers' => [['name' => 'From', 'value' => 'Buyer <buyer@example.test>'], ['name' => 'To', 'value' => $account->address], ['name' => 'Subject', 'value' => 'Agreement review']], 'body' => ['data' => rtrim(strtr(base64_encode($body), '+/', '-_'), '=')], 'parts' => [['filename' => 'terms.pdf', 'mimeType' => 'application/pdf', 'body' => ['attachmentId' => 'attachment-private', 'size' => 1200]]]]]);
    $link = app(MailLinkRepository::class)->getModel()->newQuery()->where('connection_id', $account->id)->firstOrFail();
    expect($link->remote_thread_id)->toBe('thread-private');
    expect($link->metadata['attachments'][0]['name'])->toBe('terms.pdf');
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.inbox.index', ['message' => $link->id]))->assertOk()->assertSee('Agreement review')->assertDontSee('<script>window.compromised', false);
});

it('reconciles an expired Google Calendar cursor without claiming a successful sync', function () {
    $account = communicationAccount('calendar');
    $account->update(['data' => ['selected_calendar_ids' => ['primary'], 'sync' => ['primary' => ['token' => 'expired-token']]]]);
    Http::fake(['https://www.googleapis.com/calendar/v3/users/me/calendarList*' => Http::response(['items' => [['id' => 'primary', 'summary' => 'Work', 'primary' => true, 'accessRole' => 'owner']]]), 'https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response([], 410)]);
    app(GoogleCalendar::class)->sync($account);
    expect($account->fresh()->status)->toBe('degraded');
    expect($account->fresh()->data['sync'])->not->toHaveKey('primary');
    expect($account->fresh()->synced_at)->toBeNull();
});

it('preserves native auth expiry after a failed refresh', function () {
    $account = communicationAccount();
    $account->update(['kind' => 'native', 'provider' => 'blacksync', 'credentials' => ['access_token' => 'expired', 'refresh_token' => 'expired', 'expires_at' => 0]]);
    Http::fake(['https://blacksync.si/api/oauth/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    expect(fn () => app(NativeClient::class)->token($account))->toThrow(NativeAuthException::class);
    expect($account->fresh()->status)->toBe('auth_expired');
});
