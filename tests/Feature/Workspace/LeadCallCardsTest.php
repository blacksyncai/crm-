<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Platform\BlacksyncCallHistory;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Services\CallRecords;

uses(DatabaseTransactions::class);

function cardUser(string $scope = 'global'): User
{
    $role = Role::create(['name' => 'cc-'.uniqid(), 'description' => 'test', 'permission_type' => 'all', 'permissions' => null]);

    return User::create(['name' => 'Rep '.uniqid(), 'email' => uniqid('cc-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => $scope, 'role_id' => $role->id]);
}

function cardToken(): array
{
    $user = cardUser();
    test()->actingAs($user, 'user')->post(route('admin.workspace.blacksync_tokens.store'), ['name' => 'Calling app'])->assertRedirect();
    $token = session('blacksync_token');
    auth()->guard('user')->logout();

    return [$user, $token];
}

function cardPerson(string $token): array
{
    return test()->withHeader('Authorization', 'Bearer '.$token)->json('POST', '/api/blacksync/v1/persons', ['name' => 'Test Contact', 'contact_numbers' => ['+1415555'.random_int(1000, 9999)], 'organization_name' => 'Synthetic Realty '.uniqid()])->json('data');
}

/** A call the way BlackSync AI logs it through /api/blacksync/v1/activities. */
function blacksyncCall(string $token, int $personId, array $extra = [])
{
    return test()->withHeader('Authorization', 'Bearer '.$token)->json('POST', '/api/blacksync/v1/activities', [
        'type' => 'call', 'external_id' => 'blacksync-call-'.($extra['id'] ?? uniqid()), 'is_done' => true, 'title' => 'AI call: Meeting booked',
        'person_id' => $personId, 'schedule_from' => now()->subMinutes(30)->toIso8601String(), 'schedule_to' => now()->subMinutes(27)->toIso8601String(),
        'comment' => "BlackSync AI call: Meeting booked\nAgent: Test Agent · Duration 2:40\nMeeting: Wednesday at 10:30 AM\n\nSynthetic summary: the contact agreed to a walkthrough.\n\nAgreed next step: meeting booked\nContact evidence: Ten thirty works.\n\nLead intent: Test intent value\nTimezone: Eastern\n_successful: True\n\nCall details and recording: https://blacksync.si/calls/test",
        'additional' => ($extra['additional'] ?? []) + [
            'outcome' => 'meeting_booked', 'outcome_label' => 'Meeting booked', 'direction' => 'outbound', 'duration_seconds' => 160,
            'agent' => 'Test Agent · Demo', 'summary' => 'Synthetic summary: the contact agreed to a walkthrough.',
            'transcript' => "Agent: Hi, is this the test contact?\nCustomer: Yes, speaking.\nAgent: Would ten thirty work?\nCustomer: Ten thirty works.",
            'call_url' => 'https://blacksync.si/calls/test', 'meeting_time' => 'Wednesday at 10:30 AM', 'connected' => true,
        ],
    ]);
}

it('shows a BlackSync AI call on the lead file with its player, summary, meeting, details and transcript', function () {
    [$user, $token] = cardToken();
    $person = cardPerson($token);
    blacksyncCall($token, $person['id'], ['additional' => ['recording_url' => 'https://recordings.example.test/call.ogg']])->assertCreated();
    $org = DB::table('persons')->where('id', $person['id'])->value('organization_id');

    $page = $this->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $org))->assertOk();
    $page->assertSee('Latest call')->assertSee('Outbound AI call')->assertSee('Meeting booked')->assertSee('BlackSync AI')
        ->assertSee('https://recordings.example.test/call.ogg', false)->assertSee('<div class="ws-cc-player" data-ws-player>', false)
        ->assertSee('Synthetic summary: the contact agreed to a walkthrough.')->assertSee('Meeting: Wednesday at 10:30 AM')
        ->assertSee('Ten thirty works.')->assertSee('Lead intent')->assertSee('Test intent value')->assertDontSee('_successful')
        ->assertSee('Calls & texts <span>1</span>', false);
    // Each transcript line becomes a turn, named after the agent and the contact.
    expect(substr_count($page->getContent(), 'ws-cc-turn is-agent'))->toBeGreaterThanOrEqual(2)
        ->and(substr_count($page->getContent(), 'ws-cc-turn is-contact'))->toBeGreaterThanOrEqual(2);
});

it('keeps the call page as a small link (no outside player) for on BlackSync when there is no recording file', function () {
    [$user, $token] = cardToken();
    $person = cardPerson($token);
    blacksyncCall($token, $person['id'])->assertCreated();
    $org = DB::table('persons')->where('id', $person['id'])->value('organization_id');

    $this->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $org))->assertOk()
        ->assertDontSee('Play recording on BlackSync')->assertSee('View in BlackSync')->assertSee('https://blacksync.si/calls/test', false)->assertDontSee('<div class="ws-cc-player" data-ws-player>', false);
});

it('saves notes on a BlackSync call and keeps them when BlackSync sends the call again', function () {
    [$user, $token] = cardToken();
    $person = cardPerson($token);
    $id = uniqid();
    $activity = blacksyncCall($token, $person['id'], ['id' => $id])->assertCreated()->json('data');

    $this->actingAs($user, 'user')->postJson(route('admin.workspace.calls.notes', ['kind' => 'activity', 'id' => $activity['id']]), ['notes' => 'Send the pricing sheet before Wednesday.'])
        ->assertOk()->assertJsonPath('ok', true);
    auth()->guard('user')->logout();
    blacksyncCall($token, $person['id'], ['id' => $id])->assertOk();

    $extra = json_decode(DB::table('activities')->where('id', $activity['id'])->value('additional'), true);
    expect($extra['notes'])->toBe('Send the pricing sheet before Wednesday.')->and($extra['summary'])->toContain('Synthetic summary');
    $org = DB::table('persons')->where('id', $person['id'])->value('organization_id');
    $this->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $org))->assertOk()->assertSee('Send the pricing sheet before Wednesday.');
});

it('saves notes on a CRM phone call and refuses calls outside the person\'s scope', function () {
    $owner = cardUser();
    $org = DB::table('organizations')->insertGetId(['name' => 'Synthetic Roofing '.uniqid(), 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
    $call = Communication::query()->create(['request_key' => uniqid('test:'), 'organization_id' => $org, 'user_id' => $owner->id, 'kind' => 'call',
        'direction' => 'outgoing', 'status' => 'completed', 'from_number' => '+14155550100', 'to_number' => '+15125550177', 'body' => "Agent: Hello\nCustomer: Hi there", 'data' => ['recording_url' => 'https://api.plivo.example.test/rec.mp3']]);

    $this->actingAs($owner, 'user')->postJson(route('admin.workspace.calls.notes', ['kind' => 'communication', 'id' => $call->id]), ['notes' => 'Wants a quote.'])->assertOk();
    expect($call->refresh()->data['notes'])->toBe('Wants a quote.');
    $this->get(route('admin.workspace.leads.view', $org))->assertOk()->assertSee('Wants a quote.')->assertSee('https://api.plivo.example.test/rec.mp3', false)->assertSee('CRM phone');

    $outsider = cardUser('individual');
    $this->actingAs($outsider, 'user')->postJson(route('admin.workspace.calls.notes', ['kind' => 'communication', 'id' => $call->id]), ['notes' => 'x'])->assertUnauthorized();
    expect($call->refresh()->data['notes'])->toBe('Wants a quote.');
});

it('reads transcripts as speaker turns and pulls details out of BlackSync notes', function () {
    expect(CallRecords::transcript("Agent: Hello there\nCustomer: Hi\ncontinued line\nAgent: Bye"))->toBe([
        ['side' => 'agent', 'name' => 'Agent', 'text' => 'Hello there'],
        ['side' => 'contact', 'name' => 'Contact', 'text' => 'Hi continued line'],
        ['side' => 'agent', 'name' => 'Agent', 'text' => 'Bye'],
    ])->and(CallRecords::transcript('Just a block of text'))->toBe([['side' => 'other', 'name' => '', 'text' => 'Just a block of text']])
        ->and(CallRecords::transcript(''))->toBe([]);

    [$details, $next, $quote] = CallRecords::parseNote("BlackSync AI call: Interested\nAgent: A · Duration 1:00\n\nAgreed next step: callback requested\nContact evidence: Call me Friday.\nTimeline: Next month\nDnc requested: None\nCall details and recording: https://blacksync.si/calls/x");
    expect($details)->toBe([['Timeline', 'Next month']])->and($next)->toBe('Callback requested')->and($quote)->toBe('Call me Friday.');
});

/** A BlackSync client that answers search and get_call from fixtures, and counts what it was asked. */
function fakeBlacksync(array $calls): object
{
    $fake = new class($calls) extends NativeClient
    {
        public array $asked = [];

        public function __construct(public array $calls) {}

        public function call(Connection $connection, string $tool, array $args = [], bool $write = false): array
        {
            $this->asked[] = $tool;

            return match ($tool) {
                'search' => ['results' => collect($this->calls)->map(fn ($c) => ['id' => 'call:'.$c['id'], 'title' => 'Call'])->prepend(['id' => 'contact:x', 'title' => 'Contact'])->values()->all()],
                'get_call' => collect($this->calls)->firstWhere('id', $args['call_id']),
            };
        }
    };
    app()->instance(NativeClient::class, $fake);

    return $fake;
}

it('brings past BlackSync calls into a lead file once, only for the lead\'s own numbers', function () {
    $user = cardUser();
    Connection::query()->create(['kind' => 'native', 'provider' => 'blacksync', 'user_id' => $user->id, 'address' => (string) Str::uuid(), 'status' => 'connected', 'credentials' => ['access_token' => 'x'], 'data' => ['enabled' => true, 'account_id' => 'acc']]);
    $org = DB::table('organizations')->insertGetId(['name' => 'Synthetic History Realty '.uniqid(), 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('persons')->insert(['name' => 'Test History Contact', 'organization_id' => $org, 'user_id' => $user->id, 'emails' => '[]',
        'contact_numbers' => json_encode([['value' => '(555) 555-0199', 'label' => 'work']]), 'created_at' => now(), 'updated_at' => now()]);
    $fake = fakeBlacksync([
        ['id' => 'hist-1', 'call_type' => 'outbound', 'outcome' => 'interested', 'summary' => 'Synthetic: asked for a walkthrough.', 'duration_seconds' => 107, 'to_phone' => '+15555550199',
            'agent_name' => 'Test Agent', 'started_at' => now()->subMonth()->toIso8601String(), 'url' => 'https://blacksync.si/calls/hist-1',
            'response_analysis' => ['version' => 1, 'next_action' => 'human_review', 'evidence_quote' => 'Maybe, tell me more.'],
            'extracted' => ['lead_intent' => 'sell', 'key_objections' => ['price'], '_successful' => true],
            'transcript' => [['role' => 'assistant', 'text' => 'Hi, is this the test contact?'], ['role' => 'tool', 'tool' => 'x'], ['role' => 'user', 'text' => 'Maybe, tell me more.']]],
        // Search is fuzzy: a call to someone else's number is left out.
        ['id' => 'hist-2', 'call_type' => 'outbound', 'outcome' => 'voicemail', 'duration_seconds' => 8, 'to_phone' => '+15555550111', 'started_at' => now()->toIso8601String()],
    ]);

    $history = app(BlacksyncCallHistory::class);
    expect($history->import($org))->toBe(['found' => 2, 'added' => 1])->and($history->fresh($org))->toBeTrue();
    $extra = json_decode(DB::table('activities')->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(additional, '$.external_id')) = 'blacksync-call-hist-1'")->value('additional'), true);
    expect($extra['transcript'])->toBe("Agent: Hi, is this the test contact?\nCustomer: Maybe, tell me more.")->and($extra['outcome'])->toBe('interested');

    // A second look-up adds nothing and does not fetch the call again.
    $fake->asked = [];
    expect($history->import($org)['added'])->toBe(0)->and($fake->asked)->not->toContain('get_call');

    $this->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $org))->assertOk()
        ->assertSee('Synthetic: asked for a walkthrough.')->assertSee('Interested')->assertSee('Lead intent')->assertSee('Key objections')->assertSee('Check BlackSync')
        ->assertSee('Maybe, tell me more.')->assertDontSee('_successful');
    $this->postJson(route('admin.workspace.leads.blacksync_calls', $org))->assertOk()->assertJsonPath('added', 0);
});

it('asks to connect BlackSync before looking up history', function () {
    $user = cardUser();
    $org = DB::table('organizations')->insertGetId(['name' => 'Synthetic No Account '.uniqid(), 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    Connection::query()->where('kind', 'native')->delete();

    $this->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $org))->assertOk()->assertSee('Settings → BlackSync voice platform')->assertDontSee('Check BlackSync');
    $this->postJson(route('admin.workspace.leads.blacksync_calls', $org))->assertStatus(422);
});

it('shows BlackSync AI calls in Conversations with their recording, summary, transcript and notes', function () {
    [$user, $token] = cardToken();
    $person = cardPerson($token);
    blacksyncCall($token, $person['id'], ['additional' => ['recording_url' => 'https://recordings.example.com/call.mp3', 'notes' => 'Wants pricing first.']])->assertCreated();
    blacksyncCall($token, $person['id'], ['id' => 'second', 'additional' => ['direction' => 'inbound']])->assertCreated();

    $page = $this->actingAs($user, 'user')->get(route('admin.workspace.conversations.index'))->assertOk();
    $page->assertSee('https://recordings.example.com/call.mp3', false)->assertSee('data-ws-player', false)
        ->assertSee('Synthetic summary: the contact agreed to a walkthrough.')->assertSee('Ten thirty works.')->assertSee('Wants pricing first.')
        ->assertSee('Test Contact')->assertSee('Meeting booked');

    $calls = $this->get(route('admin.workspace.conversations.index', ['channel' => 'calls', 'direction' => 'in']))->assertOk();
    expect(substr_count($calls->getContent(), 'data-ws-callcard'))->toBe(1);

    // Someone without access to that contact's company sees none of it.
    $other = cardUser('individual');
    $this->actingAs($other, 'user')->get(route('admin.workspace.conversations.index'))->assertOk()->assertDontSee('Synthetic summary: the contact agreed');
});
