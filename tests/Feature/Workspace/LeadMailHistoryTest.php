<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;
use Webkul\Workspace\Jobs\SyncMailbox;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\MailLink;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Platform\Gmail;
use Webkul\Workspace\Services\FileResponse;
use Webkul\Workspace\Services\Mailboxes;

uses(DatabaseTransactions::class);
beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    test()->actingAs(getDefaultAdmin(), 'user');
});
function historyAccount($user = null)
{
    return Connection::create(['kind' => 'mailbox', 'provider' => 'google', 'user_id' => ($user ?? getDefaultAdmin())->id, 'address' => uniqid().'@mail.test', 'status' => 'connected', 'credentials' => ['access_token' => 'test-token', 'expires_at' => time() + 3600], 'data' => []]);
}
function historyMessage(string $subject)
{
    return ['id' => 'message-'.$subject, 'threadId' => 'thread-'.$subject, 'internalDate' => '1577836800000', 'labelIds' => ['SENT'], 'payload' => ['mimeType' => 'text/plain', 'headers' => [['name' => 'From', 'value' => 'rep@mail.test'], ['name' => 'To', 'value' => 'buyer@history.test'], ['name' => 'Subject', 'value' => $subject]], 'body' => ['data' => rtrim(strtr(base64_encode('Old conversation'), '+/', '-_'), '=')], 'parts' => [['filename' => $subject.'.pdf', 'body' => ['attachmentId' => 'file-'.$subject, 'size' => 1200]]]]];
}

it('matches historical sent mail to shared leads while keeping other mailboxes private', function () {
    $admin = getDefaultAdmin();
    $teammate = User::create(['name' => 'Teammate', 'email' => uniqid().'@example.test', 'password' => bcrypt('test'), 'status' => 1, 'role_id' => $admin->role_id, 'view_permission' => 'individual']);
    $org = Organization::create(['name' => 'Shared buyer', 'user_id' => $teammate->id]);
    Person::create(['name' => 'Buyer', 'organization_id' => $org->id, 'user_id' => $teammate->id, 'emails' => [['value' => 'buyer@history.test', 'label' => 'work']], 'contact_numbers' => []]);
    app(Gmail::class)->persist(historyAccount(), historyMessage('Visible history'));
    app(Gmail::class)->persist(historyAccount($teammate), historyMessage('Other mailbox secret'));
    test()->get(route('admin.workspace.leads.view', $org->id))->assertOk()->assertSee('Visible history')->assertSee('Visible history.pdf')->assertDontSee('Other mailbox secret');
    test()->get(route('admin.workspace.inbox.index', ['organization' => $org->id]))->assertOk()->assertSee('Visible history')->assertDontSee('Other mailbox secret');
});

it('imports older Gmail pages using a stable cursor and an unrestricted date range', function () {
    $account = historyAccount();
    $account->update(['data' => ['sync_since' => 0, 'history_import' => 'all']]);
    Http::fake(function ($r) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        if (str_ends_with($path, '/profile')) {
            return Http::response(['historyId' => 'anchor-1']);
        }if (str_ends_with($path, '/messages')) {
            return Http::response(['messages' => [['id' => 'old-1']], 'nextPageToken' => 'older-page']);
        }

        return Http::response(historyMessage('Old page'));
    });
    app(Mailboxes::class)->sync($account);
    expect($account->fresh()->data['cursor'])->toBe('older-page');
    expect($account->fresh()->status)->toBe('queued');
    expect(MailLink::where('connection_id', $account->id)->count())->toBe(1);
    Http::assertSent(fn ($r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/messages') && ! str_contains($r->url(), 'after%3A') && ! str_contains($r->url(), 'after:'));
    (new SyncMailbox($account->id))->handle(app(Mailboxes::class));
    Queue::assertPushed(SyncMailbox::class, fn ($job) => $job->queue === 'mail-history');
    expect(MailLink::where('connection_id', $account->id)->count())->toBe(1);
});

it('queues full history for the owner and rejects another member', function () {
    $account = historyAccount();
    $account->update(['data' => ['history_id' => 'old-anchor']]);
    test()->post(route('admin.workspace.mailboxes.history', $account->id), ['range' => 'all'])->assertRedirect();
    expect($account->fresh()->data['sync_since'])->toBe(0);
    expect($account->fresh()->data)->not->toHaveKey('history_id');
    Queue::assertPushed(SyncMailbox::class);
    $other = User::create(['name' => 'Other', 'email' => uniqid().'@example.test', 'password' => bcrypt('test'), 'status' => 1, 'role_id' => getDefaultAdmin()->role_id, 'view_permission' => 'individual']);
    test()->actingAs($other, 'user')->postJson(route('admin.workspace.mailboxes.history', $account->id), ['range' => 'all'])->assertNotFound();
});

it('stores lead documents encrypted and protects download access', function () {
    $org = Organization::create(['name' => 'Document client', 'user_id' => getDefaultAdmin()->id]);
    test()->post(route('admin.workspace.documents.upload', $org->id), ['document' => UploadedFile::fake()->createWithContent('agreement.txt', 'Private agreement content')])->assertRedirect();
    $doc = Record::where('kind', 'document')->where('organization_id', $org->id)->firstOrFail();
    expect($doc->getRawOriginal('data'))->not->toContain('Private agreement content');
    test()->get(route('admin.workspace.documents.download', [$org->id, $doc->id]))->assertOk()->assertContent('Private agreement content');
    $other = User::create(['name' => 'Other', 'email' => uniqid().'@example.test', 'password' => bcrypt('test'), 'status' => 1, 'role_id' => getDefaultAdmin()->role_id, 'view_permission' => 'individual']);
    test()->actingAs($other, 'user')->getJson(route('admin.workspace.documents.download', [$org->id, $doc->id]))->assertUnauthorized();
});

it('keeps an earlier matching conversation visible when its latest message is internal', function () {
    $org = Organization::create(['name' => 'Buyer context', 'user_id' => getDefaultAdmin()->id]);
    Person::create(['name' => 'Buyer', 'organization_id' => $org->id, 'user_id' => getDefaultAdmin()->id, 'emails' => [['value' => 'buyer@history.test', 'label' => 'work']], 'contact_numbers' => []]);
    $account = historyAccount();
    $old = historyMessage('Matching older message');
    $old['threadId'] = 'same-thread';
    app(Gmail::class)->persist($account, $old);
    $new = historyMessage('Internal latest message');
    $new['threadId'] = 'same-thread';
    $new['internalDate'] = (string) (time() * 1000);
    $new['payload']['headers'][1]['value'] = 'internal@company.test';
    app(Gmail::class)->persist($account, $new);
    // The internal reply belongs to the same conversation, so the thread stays filed under the buyer (shown by its latest message).
    test()->get(route('admin.workspace.inbox.index', ['organization' => $org->id]))->assertOk()->assertSee('Internal latest message');
    $link = MailLink::where('connection_id', $account->id)->where('remote_id', $old['id'])->first();
    test()->get(route('admin.workspace.inbox.index', ['organization' => $org->id, 'message' => $link->id, 'panel' => 1]))->assertOk()->assertSee('Internal latest message')->assertSee('ws-embedded');
});

it('continues receiving new mail while older Gmail pages are importing', function () {
    $account = historyAccount();
    $account->update(['data' => ['sync_since' => 0, 'history_import' => 'all', 'cursor' => 'older-page', 'history_id' => 'anchor-0', 'bootstrap_history_id' => 'anchor-0']]);
    Http::fake(function ($r) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        if (str_ends_with($path, '/history')) {
            return Http::response(['history' => [['messagesAdded' => [['message' => ['id' => 'new-message']]]]], 'historyId' => 'anchor-1']);
        }
        if (str_ends_with($path, '/messages')) {
            return Http::response(['messages' => [['id' => 'old-message']], 'nextPageToken' => 'even-older-page']);
        }
        $message = historyMessage(str_ends_with($path, '/new-message') ? 'New during history' : 'Older message');
        $message['id'] = basename($path);

        return Http::response($message);
    });
    app(Mailboxes::class)->sync($account);
    expect(MailLink::where('connection_id', $account->id)->count())->toBe(2);
    expect($account->fresh()->data['history_id'])->toBe('anchor-1');
    expect($account->fresh()->data['cursor'])->toBe('even-older-page');
});

it('downloads small inline Gmail attachments through the same private file access', function () {
    $account = historyAccount();
    $message = historyMessage('Inline agreement');
    $message['payload']['parts'] = [['filename' => 'small.txt', 'mimeType' => 'text/plain', 'body' => ['data' => rtrim(strtr(base64_encode('Private inline file'), '+/', '-_'), '='), 'size' => 19]]];
    app(Gmail::class)->persist($account, $message);
    $link = MailLink::where('connection_id', $account->id)->first();
    expect($link->metadata['attachments'][0]['id'])->toBe('inline:0.0');
    Http::fake(['https://gmail.googleapis.com/gmail/v1/users/me/messages/*' => Http::response($message)]);
    test()->get(route('admin.workspace.mail.attachment', [$link->id, 'inline:0.0']))->assertOk()->assertContent('Private inline file');
});

it('downloads provider attachments and rejects another mailbox owner before fetching bytes', function () {
    $account = historyAccount();
    $message = historyMessage('Download agreement');
    app(Gmail::class)->persist($account, $message);
    $link = MailLink::where('connection_id', $account->id)->first();
    Http::fake(['https://gmail.googleapis.com/gmail/v1/users/me/messages/*/attachments/*' => Http::response(['data' => rtrim(strtr(base64_encode('Private PDF bytes'), '+/', '-_'), '=')])]);
    test()->get(route('admin.workspace.mail.attachment', [$link->id, 'file-Download agreement']))->assertOk()->assertContent('Private PDF bytes');
    $other = User::create(['name' => 'Other', 'email' => uniqid().'@example.test', 'password' => bcrypt('test'), 'status' => 1, 'role_id' => getDefaultAdmin()->role_id, 'view_permission' => 'individual']);
    test()->actingAs($other, 'user')->getJson(route('admin.workspace.mail.attachment', [$link->id, 'file-Download agreement']))->assertNotFound();
    Http::assertSentCount(1);
});

it('recovers from an expired token and Google rate limits, and skips one unreadable message', function () {
    Sleep::fake();
    config(['workspace.mailboxes.google' => ['client_id' => 'client', 'client_secret' => 'secret']]);
    $account = historyAccount();
    $account->update(['credentials' => ['access_token' => 'stale-token', 'refresh_token' => 'refresh', 'expires_at' => time() + 3600], 'data' => ['sync_since' => 0, 'history_import' => 'all', 'bootstrap_history_id' => 'anchor-1']]);
    $calls = [];
    Http::fake(function ($r) use (&$calls) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        if (str_contains($r->url(), 'oauth2.googleapis.com/token')) {
            return Http::response(['access_token' => 'fresh-token', 'expires_in' => 3600]);
        }
        if (str_ends_with($path, '/messages')) {
            return Http::response(['messages' => [['id' => 'expired'], ['id' => 'limited'], ['id' => 'broken']]]);
        }
        $id = basename($path);
        $calls[$id] = ($calls[$id] ?? 0) + 1;
        if ($id === 'expired' && $r->header('Authorization')[0] === 'Bearer stale-token') {
            return Http::response(['error' => ['status' => 'UNAUTHENTICATED']], 401);
        }
        if ($id === 'limited' && $calls[$id] === 1) {
            return Http::response(['error' => ['errors' => [['reason' => 'rateLimitExceeded']]]], 429);
        }
        if ($id === 'broken') {
            return Http::response(['error' => ['errors' => [['reason' => 'backendError']]]], 500);
        }

        return Http::response(historyMessage('Recovered '.$id));
    });

    app(Mailboxes::class)->sync($account);

    expect(MailLink::where('connection_id', $account->id)->count())->toBe(2)
        ->and($account->fresh()->credentials['access_token'])->toBe('fresh-token');
});

it('serves the inbox list and a thread as JSON for the mail app, without CSS left from stripped styles', function () {
    $account = historyAccount();
    $message = historyMessage('Pricing question');
    $message['payload']['body']['data'] = rtrim(strtr(base64_encode('@media only screen{.x{}}Hi Sarah, can you send {pricing}? &amp;zwnj;'), '+/', '-_'), '=');
    app(Gmail::class)->persist($account, $message);
    $link = MailLink::where('connection_id', $account->id)->where('remote_id', $message['id'])->firstOrFail();

    test()->getJson(route('admin.workspace.inbox.index', ['account' => $account->id]))->assertOk()
        ->assertJsonPath('threads.0.subject', 'Pricing question')
        ->assertJsonStructure(['threads' => [['id', 'from', 'subject', 'preview', 'date', 'isRead']], 'page', 'hasMore', 'total']);

    $thread = test()->getJson(route('admin.workspace.mail.thread', $link->id))->assertOk()->json();
    expect(collect($thread['messages'])->pluck('body')->implode(' '))->toContain('Hi Sarah, can you send {pricing}?')->not->toContain('@media')->not->toContain('zwnj');

    $other = User::create(['name' => 'Other', 'email' => uniqid().'@example.test', 'password' => bcrypt('test'), 'status' => 1, 'role_id' => getDefaultAdmin()->role_id, 'view_permission' => 'individual']);
    test()->actingAs($other, 'user')->getJson(route('admin.workspace.mail.thread', $link->id))->assertNotFound();
});

it('shows emails, calls with transcripts and every file on the company profile', function () {
    $org = Organization::create(['name' => 'Profile client', 'user_id' => getDefaultAdmin()->id]);
    Person::create(['name' => 'Buyer', 'organization_id' => $org->id, 'user_id' => getDefaultAdmin()->id, 'emails' => [['value' => 'buyer@history.test', 'label' => 'work']], 'contact_numbers' => [['value' => '+14155550123', 'label' => 'work']]]);
    $account = historyAccount();
    app(Gmail::class)->persist($account, historyMessage('Signed agreement'));
    Communication::create(['organization_id' => $org->id, 'user_id' => getDefaultAdmin()->id, 'kind' => 'call', 'direction' => 'outbound', 'status' => 'completed', 'from_number' => '+14155550999', 'to_number' => '+14155550123', 'remote_id' => uniqid(), 'request_key' => uniqid(), 'body' => 'We need the security questionnaire.', 'data' => ['recording_url' => 'https://media.example.test/call.mp3', 'duration_seconds' => 95, 'analysis' => ['summary' => 'Buyer wants the questionnaire.']]]);
    Communication::create(['organization_id' => $org->id, 'user_id' => getDefaultAdmin()->id, 'kind' => 'call', 'direction' => 'outbound', 'status' => 'completed', 'from_number' => '+1', 'to_number' => '+2', 'remote_id' => uniqid(), 'request_key' => uniqid(), 'data' => ['recording_url' => 'javascript:alert(1)']]);
    test()->post(route('admin.workspace.documents.upload', $org->id), ['document' => UploadedFile::fake()->createWithContent('proposal.pdf', '%PDF-1.4 proposal')])->assertRedirectContains('#files');

    test()->get(route('admin.workspace.leads.view', $org->id))->assertOk()
        ->assertSee('data-ws-tab="files"', false)
        ->assertSee('Signed agreement')
        ->assertSee('Outbound call · Buyer')
        ->assertSee('We need the security questionnaire.')
        ->assertSee('Buyer wants the questionnaire.')
        ->assertSee('src="https://media.example.test/call.mp3"', false)
        ->assertDontSee('javascript:alert(1)', false)
        ->assertSee('Signed agreement.pdf')
        ->assertSee('proposal.pdf');
});

it('opens previewable lead files in the browser and always downloads anything else', function () {
    $org = Organization::create(['name' => 'Preview client', 'user_id' => getDefaultAdmin()->id]);
    foreach (['deck.pdf' => '%PDF-1.4', 'photo.png' => 'png', 'page.html' => '<script>alert(1)</script>', 'vector.svg' => '<svg onload="alert(1)"/>'] as $name => $body) {
        test()->post(route('admin.workspace.documents.upload', $org->id), ['document' => UploadedFile::fake()->createWithContent($name, $body)]);
    }
    $documents = Record::where('kind', 'document')->where('organization_id', $org->id)->get()->keyBy('title');
    $open = fn ($name) => test()->get(route('admin.workspace.documents.download', [$org->id, $documents[$name]->id, 'inline' => 1]));

    if ($documents->has('deck.pdf')) {
        $open('deck.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline; filename="deck.pdf"');
    }
    if ($documents->has('photo.png')) {
        expect($open('photo.png')->headers->get('Content-Security-Policy'))->toContain('sandbox');
    }
    $risky = FileResponse::make('<script>alert(1)</script>', 'page.html', true);
    expect($risky->headers->get('Content-Type'))->toBe('application/octet-stream')->and($risky->headers->get('Content-Disposition'))->toStartWith('attachment');
    expect(FileResponse::make('<svg/>', 'vector.svg', true)->headers->get('Content-Disposition'))->toStartWith('attachment');
    test()->get(route('admin.workspace.documents.download', [$org->id, $documents->first()->id]))->assertHeader('Content-Type', 'application/octet-stream');
});
