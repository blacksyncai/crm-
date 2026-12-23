<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Ai\Agent;
use Webkul\Workspace\Ai\Assistant;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Platform\Gmail;
use Webkul\Workspace\Services\MailHtml;
use Webkul\Workspace\Services\NeedsReply;

uses(DatabaseTransactions::class);

function inboxMailbox(string $address = 'me@ourco.example.com'): int
{
    return DB::table('workspace_connections')->insertGetId(['user_id' => getDefaultAdmin()->id, 'kind' => 'mailbox', 'provider' => 'google', 'address' => $address, 'credentials' => '', 'status' => 'connected', 'created_at' => now(), 'updated_at' => now()]);
}

function inboxMail(int $mailbox, string $from, string $subject, string $body, ?int $personId, array $folders = ['inbox'], int $minutesAgo = 60): int
{
    $email = DB::table('emails')->insertGetId(['subject' => $subject, 'source' => 'email', 'name' => $from, 'reply' => $body, 'from' => json_encode([$from]), 'folders' => json_encode($folders), 'person_id' => $personId, 'is_read' => 0, 'unique_id' => uniqid(), 'message_id' => uniqid().'@t', 'created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()]);

    return DB::table('workspace_mail_links')->insertGetId(['connection_id' => $mailbox, 'email_id' => $email, 'remote_id' => uniqid(), 'remote_thread_id' => 't'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
}

it('shows email as the sender wrote it, with clickable links and nothing unsafe', function () {
    $html = app(MailHtml::class)->render('<html><head><style>p{}</style></head><body><p onclick="x()">See <a href="https://example.com/deck">the deck</a> <a href="javascript:alert(1)">bad</a></p><script>alert(1)</script><form><input name="p"></form><img src="https://example.com/a.png" onerror="x()"></body></html>');

    expect($html)->toContain('href="https://example.com/deck"')->toContain('target="_blank"')->toContain('<img src="https://example.com/a.png"')
        ->not->toContain('javascript:')->not->toContain('<script')->not->toContain('onclick')->not->toContain('onerror')->not->toContain('<form')->not->toContain('<input');

    $plain = app(MailHtml::class)->render("Hi,\nthe link: https://example.com/x?a=1. Mail me@example.com\n2 < 3 > 1");
    expect($plain)->toContain('<a href="https://example.com/x?a=1"')->toContain('href="mailto:me@example.com"')->toContain('2 &lt; 3 &gt; 1');
});

it('sends the formatted body with each message of a conversation', function () {
    $mailbox = inboxMailbox();
    $link = inboxMail($mailbox, 'ann@client.example.com', 'Deck', '<p>Here is <a href="https://example.com/deck">the deck</a></p>', null);

    $thread = test()->actingAs(getDefaultAdmin(), 'user')->getJson(route('admin.workspace.mail.thread', $link))->assertOk()->json();

    expect($thread['messages'][0]['html'])->toContain('href="https://example.com/deck"')
        ->and($thread['messages'][0]['body'])->toContain('Here is the deck');
});

it('keeps calendar notices, automated mail, teammates and sign-offs out of Needs reply', function () {
    $admin = getDefaultAdmin();
    $org = Organization::query()->create(['name' => 'NR Client Co', 'user_id' => $admin->id]);
    $person = Person::query()->create(['name' => 'Nia Client', 'organization_id' => $org->id, 'user_id' => $admin->id, 'emails' => [['value' => 'nia@client.example.com', 'label' => 'work']]]);
    $mailbox = inboxMailbox();
    $real = inboxMail($mailbox, 'nia@client.example.com', 'Re: pricing', '<p>Can we do Friday instead?</p>', $person->id);
    inboxMail($mailbox, 'nia@client.example.com', 'Accepted: Discovery call @ Fri', 'Nia has accepted this invitation.', $person->id);
    inboxMail($mailbox, 'nia@client.example.com', 'Re: contract', "Thanks so much!\n\nOn Tue, Dec 1, 2026 at 9:00 AM Me wrote:\n> Here it is?", $person->id);
    inboxMail($mailbox, 'noreply@client.example.com', 'Your receipt', 'Receipt attached', $person->id);
    inboxMail($mailbox, 'teammate@ourco.example.com', 'Fwd: lead', 'Can you take this one?', $person->id);

    $ids = test()->actingAs($admin, 'user')->getJson(route('admin.workspace.inbox.index', ['view' => 'needs_reply']))->assertOk()->json('threads.*.id');

    expect($ids)->toBe([$real]);
    expect(app(NeedsReply::class)->isCloser('All sounds good.'))->toBeTrue()
        ->and(app(NeedsReply::class)->isCloser('Thanks, can you send the invoice?'))->toBeFalse()
        ->and(app(NeedsReply::class)->isCloser('I will be back tomorrow, only off on the 24th.'))->toBeFalse();
});

it('keeps Jarvis drafts for review, and only marks one sent after a confirmed send', function () {
    $admin = getDefaultAdmin();
    $org = Organization::query()->create(['name' => 'JD Draft Co', 'user_id' => $admin->id]);
    Person::query()->create(['name' => 'Dee Draft', 'organization_id' => $org->id, 'user_id' => $admin->id, 'emails' => [['value' => 'dee@draft.example.com', 'label' => 'work']]]);
    $assistant = Mockery::mock(Assistant::class);
    $assistant->shouldReceive('draftEmail')->andReturn(['subject' => 'Quick follow-up', 'body' => 'Hi Dee, checking in.']);
    app()->instance(Assistant::class, $assistant);

    $draft = app(Agent::class)->draft($org->fresh(), 'Follow up on the demo', $admin);
    expect($draft['id'])->toBeInt()->and($draft['review_url'])->toContain('view=jarvis');

    $list = test()->actingAs($admin, 'user')->getJson(route('admin.workspace.inbox.index', ['view' => 'jarvis']))->assertOk()->json('jarvisDrafts');
    expect(collect($list)->firstWhere('id', $draft['id']))->toMatchArray(['to' => 'dee@draft.example.com', 'subject' => 'Quick follow-up', 'lead' => 'JD Draft Co']);

    test()->putJson(route('admin.workspace.mail.jarvis.update', $draft['id']), ['subject' => 'Edited', 'body' => 'New body'])->assertOk();
    expect(DB::table('workspace_records')->where('id', $draft['id'])->value('status'))->toBe('pending')
        ->and(json_decode(DB::table('workspace_records')->where('id', $draft['id'])->value('data'), true)['subject'])->toBe('Edited');

    // Sending without the confirm step is refused, and the draft stays waiting.
    test()->postJson(route('admin.workspace.mail.compose'), ['account_id' => inboxMailbox(), 'request_id' => (string) Str::uuid(), 'to' => 'dee@draft.example.com', 'subject' => 'Edited', 'body' => 'New body', 'format' => 'plain', 'action' => 'send', 'jarvis_draft_id' => $draft['id']])->assertStatus(422);
    expect(DB::table('workspace_records')->where('id', $draft['id'])->value('status'))->toBe('pending');
    Http::assertNothingSent();

    test()->postJson(route('admin.workspace.mail.jarvis.dismiss', $draft['id']))->assertOk();
    expect(DB::table('workspace_records')->where('id', $draft['id'])->value('status'))->toBe('dismissed')
        ->and(test()->getJson(route('admin.workspace.inbox.index', ['view' => 'jarvis']))->json('jarvisDrafts'))->toBe([]);
});

function gmailMessage(string $id, string $thread, array $labels, string $from, string $to, string $html, string $cc = ''): array
{
    $enc = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');

    return ['id' => $id, 'threadId' => $thread, 'internalDate' => (string) (now()->timestamp * 1000), 'labelIds' => $labels, 'payload' => ['mimeType' => 'multipart/alternative', 'headers' => array_values(array_filter([['name' => 'From', 'value' => $from], ['name' => 'To', 'value' => $to], $cc ? ['name' => 'Cc', 'value' => $cc] : null, ['name' => 'Subject', 'value' => 'Proposal']])),
        'parts' => [['mimeType' => 'text/plain', 'body' => ['data' => $enc(strip_tags($html))]], ['mimeType' => 'text/html', 'body' => ['data' => $enc($html)]]]]];
}

it('keeps the formatting and links of synced Gmail, and files mail under the right contact', function () {
    $admin = getDefaultAdmin();
    $org = Organization::query()->create(['name' => 'GS Sync Co', 'user_id' => $admin->id]);
    $cc = Person::query()->create(['name' => 'Cara Cc', 'organization_id' => $org->id, 'user_id' => $admin->id, 'emails' => [['value' => 'cara@sync.example.com', 'label' => 'work']]]);
    $account = Connection::query()->create(['kind' => 'mailbox', 'provider' => 'google', 'user_id' => $admin->id, 'address' => 'me@ourco.example.com', 'credentials' => ['access_token' => 'fake', 'expires_at' => time() + 3600], 'data' => []]);
    $gmail = app(Gmail::class);

    // Sent to someone unknown, copying a contact: filed under the contact, with its link intact.
    $gmail->persist($account, gmailMessage('m1', 'th1', ['SENT'], 'Me <me@ourco.example.com>', 'new.person@elsewhere.example.com', '<p>See <a href="https://example.com/proposal">the proposal</a><script>x()</script></p>', 'cara@sync.example.com'));
    // A reply from a different, unknown address in the same thread stays with that contact.
    $gmail->persist($account, gmailMessage('m2', 'th1', ['INBOX'], 'Assistant <assistant@elsewhere.example.com>', 'me@ourco.example.com', '<div>Looks good.</div>'));

    $emails = DB::table('workspace_mail_links as l')->join('emails as e', 'e.id', '=', 'l.email_id')->where('l.connection_id', $account->id)->orderBy('l.remote_id')->get(['e.person_id', 'e.reply']);
    expect($emails[0]->person_id)->toBe($cc->id)->and($emails[1]->person_id)->toBe($cc->id)
        ->and($emails[0]->reply)->toContain('href="https://example.com/proposal"')->not->toContain('<script');
});

it('brings older synced mail up to full formatting a few messages at a time', function () {
    $admin = getDefaultAdmin();
    $account = Connection::query()->create(['kind' => 'mailbox', 'provider' => 'google', 'user_id' => $admin->id, 'address' => 'me@ourco.example.com', 'credentials' => ['access_token' => 'fake', 'expires_at' => time() + 3600], 'data' => []]);
    $link = inboxMail($account->id, 'ann@client.example.com', 'Old', 'Old plain body', null);
    DB::table('workspace_mail_links')->where('id', $link)->update(['remote_id' => 'old1']);
    Http::fake(['https://gmail.googleapis.com/gmail/v1/users/me/messages/old1*' => Http::response(gmailMessage('old1', 't', ['INBOX'], 'ann@client.example.com', 'me@ourco.example.com', '<p>Now with <a href="https://example.com/a">a link</a></p>'))]);

    $done = app(Gmail::class)->upgradeBodies($account->fresh());

    $email = DB::table('workspace_mail_links')->where('id', $link)->value('email_id');
    expect($done)->toBe(1)->and(DB::table('emails')->where('id', $email)->value('reply'))->toContain('href="https://example.com/a"')
        ->and($account->fresh()->data['bodies_done'] ?? null)->not->toBeNull();
});
