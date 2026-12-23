<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;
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

it('excludes another users private mailbox message from a shared company timeline', function () {
    $user = getDefaultAdmin();
    $other = User::create(['name' => 'Private mailbox owner', 'email' => uniqid().'@example.test', 'password' => bcrypt('test-only'), 'role_id' => $user->role_id, 'status' => 1, 'view_permission' => 'global']);
    $company = Organization::create(['name' => uniqid('Shared company '), 'user_id' => $user->id]);
    $person = Person::create(['name' => 'Shared prospect', 'user_id' => $other->id, 'organization_id' => $company->id, 'emails' => [['label' => 'work', 'value' => 'private-buyer@example.test']]]);
    $account = communicationAccount();
    $account->update(['user_id' => $other->id]);
    app(Gmail::class)->persist($account, ['id' => 'private-timeline', 'threadId' => 'private-timeline', 'labelIds' => ['INBOX'], 'payload' => ['mimeType' => 'text/plain', 'headers' => [['name' => 'From', 'value' => 'private-buyer@example.test'], ['name' => 'Subject', 'value' => 'Mailbox private subject must stay private']], 'body' => ['data' => base64_encode('Private email body')]]]);
    test()->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $company->id))->assertOk()->assertDontSee('Mailbox private subject must stay private');
    test()->withHeader('X-Requested-With', 'XMLHttpRequest')->get(route('admin.mail.index', ['route' => 'inbox']))->assertOk()->assertDontSee('Mailbox private subject must stay private');
});

it('returns a safe actionable error when Gmail modify permission is missing', function () {
    $account = communicationAccount();
    app(Gmail::class)->persist($account, ['id' => 'permission-message', 'labelIds' => ['INBOX'], 'payload' => ['headers' => [['name' => 'From', 'value' => 'buyer@example.test'], ['name' => 'Subject', 'value' => 'Permission check']]]]);
    $link = app(MailLinkRepository::class)->getModel()->newQuery()->where('connection_id', $account->id)->firstOrFail();
    Http::fake(['https://gmail.googleapis.com/gmail/v1/users/me/messages/permission-message/modify' => Http::response(['error' => 'provider-internal-detail-must-not-render'], 403)]);
    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.mail.modify', $link->id), ['action' => 'read'])->assertStatus(422)->assertJsonPath('message', 'Gmail did not confirm the change. Reconnect if modify permission is missing.')->assertDontSee('provider-internal-detail-must-not-render');
    test()->post(route('admin.workspace.mail.modify', $link->id), ['action' => 'read'])->assertStatus(422)->assertSee('Connection needs attention')->assertDontSee('provider-internal-detail-must-not-render');
});

it('reads every Google calendar the person owns or edits until they pick, then only their pick', function () {
    $account = communicationAccount('calendar');
    $account->update(['data' => ['selected_calendar_ids' => ['primary']]]);
    Http::fake([
        'https://www.googleapis.com/calendar/v3/users/me/calendarList*' => Http::response(['items' => [
            ['id' => 'primary', 'summary' => 'Work', 'primary' => true, 'accessRole' => 'owner'],
            ['id' => 'sales@group.calendar.google.com', 'summary' => 'Sales calls', 'accessRole' => 'writer'],
            ['id' => 'en.usa#holiday@group.v.calendar.google.com', 'summary' => 'Holidays', 'accessRole' => 'reader'],
        ]]),
        'https://www.googleapis.com/calendar/v3/calendars/*' => Http::response(['items' => [], 'nextSyncToken' => 't']),
    ]);
    app(GoogleCalendar::class)->sync($account);
    expect($account->fresh()->data['selected_calendar_ids'])->toBe(['primary', 'sales@group.calendar.google.com']);

    $account->update(['data' => array_merge($account->fresh()->data, ['selected_calendar_ids' => ['sales@group.calendar.google.com', 'gone@x'], 'calendars_chosen' => true])]);
    app(GoogleCalendar::class)->sync($account);
    expect($account->fresh()->data['selected_calendar_ids'])->toBe(['sales@group.calendar.google.com'])->and($account->fresh()->status)->toBe('connected');
});
