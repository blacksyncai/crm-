<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Workspace\Platform\SalesCalls;
use Webkul\Workspace\Services\CallRecords;

uses(DatabaseTransactions::class);

beforeEach(fn () => config(['services.mistral.key' => null, 'workspace.ai.mistral.key' => null]));

function scLead(string $name = 'SC Fixture Realty'): array
{
    $org = Organization::create(['name' => $name.' '.uniqid(), 'user_id' => getDefaultAdmin()->id]);
    $person = Person::create(['name' => 'Lenny Fixture', 'emails' => [['value' => 'lenny@fixture.example.test', 'label' => 'work']], 'contact_numbers' => [], 'organization_id' => $org->id, 'user_id' => getDefaultAdmin()->id]);

    return [$org, $person];
}

it('logs a sales call with a result and notes, and shows it in the tab and on the lead', function () {
    [$org, $person] = scLead();
    $this->actingAs(getDefaultAdmin(), 'user');

    $this->get(route('admin.workspace.conversations.index', ['channel' => 'sales']))->assertOk()->assertSee('Sales calls')->assertSee('Log a sales call');
    $this->post(route('admin.workspace.sales_calls.store'), [])->assertStatus(422);

    $this->post(route('admin.workspace.sales_calls.store'), ['organization_id' => $org->id, 'title' => 'Discovery call', 'result' => 'not_closed',
        'notes' => 'Wants AI follow-up for open house leads. Budget approval next week.', 'occurred_at' => '2026-12-23 11:00', 'duration_minutes' => 45])
        ->assertRedirect()->assertSessionHas('success');

    $activity = DB::table('activities')->where('title', 'Discovery call')->latest('id')->first();
    $extra = json_decode($activity->additional, true);
    expect($activity->type)->toBe('call')->and((int) $activity->is_done)->toBe(1)->and($extra['sales_call'])->toBeTrue()->and($extra['result'])->toBe('not_closed')
        ->and(DB::table('workspace_organization_activities')->where(['activity_id' => $activity->id, 'organization_id' => $org->id])->exists())->toBeTrue()
        ->and(DB::table('person_activities')->where(['activity_id' => $activity->id, 'person_id' => $person->id])->exists())->toBeTrue();

    $this->get(route('admin.workspace.conversations.index', ['channel' => 'sales']))->assertOk()->assertSee('Discovery call')->assertSee('Not closed')->assertSee('Budget approval next week');
    $this->get(route('admin.workspace.conversations.index', ['channel' => 'sales', 'result' => 'closed']))->assertOk()->assertDontSee('Budget approval next week');
    $this->get(route('admin.workspace.leads.view', $org->id))->assertOk()->assertSee('Discovery call')->assertSee('Sales call')->assertSee('Not closed');

    $this->put(route('admin.workspace.sales_calls.update', $activity->id), ['result' => 'follow_up', 'notes' => 'Updated notes', 'follow_up' => 'Hi Lenny, thanks!'])->assertRedirect();
    $extra = json_decode(DB::table('activities')->where('id', $activity->id)->value('additional'), true);
    expect($extra['result'])->toBe('follow_up')->and($extra['follow_up'])->toBe('Hi Lenny, thanks!')
        ->and(DB::table('activities')->where('id', $activity->id)->value('comment'))->toBe('Updated notes');
    $this->get(route('admin.workspace.leads.view', $org->id))->assertSee('Follow-up drafted')->assertSee('Hi Lenny, thanks!');
});

it('drafts a follow-up and moves it to email drafts without sending', function () {
    [$org] = scLead();
    $this->actingAs(getDefaultAdmin(), 'user');
    $id = app(SalesCalls::class)->create(['organization_id' => $org->id, 'result' => 'follow_up', 'notes' => 'Talked pricing.'], getDefaultAdmin()->id);

    $text = $this->postJson(route('admin.workspace.sales_calls.follow_up', $id))->assertOk()->json('follow_up');
    expect($text)->toContain('Hi Lenny')->toContain('next steps');

    $this->post(route('admin.workspace.sales_calls.to_drafts', $id))->assertRedirect();
    $draft = DB::table('workspace_records')->where('kind', 'jarvis_draft')->latest('id')->first();
    expect($draft->status)->toBe('pending')->and(json_decode($draft->data, true))->toMatchArray(['to' => 'lenny@fixture.example.test', 'body' => $text])
        ->and(DB::table('emails')->where('subject', 'Following up on our call')->exists())->toBeFalse();
});

it('suggests calls from meeting-notes emails and links them to the right contact', function () {
    [$org, $person] = scLead();
    $this->actingAs(getDefaultAdmin(), 'user');
    $html = '<p>Meeting Summary</p><ul><li>Lenny wants open house follow-up</li></ul><a href="https://app.bubbles.example/r/123">View the meeting recording</a>';
    $email = DB::table('emails')->insertGetId(['subject' => 'Full summary & 2 action items for Zee — Discovery Call between BlackSync and Lenny Fixture', 'source' => 'email', 'name' => 'Bubbles Notetaker',
        'reply' => $html, 'from' => json_encode(['notes@bubbles.example']), 'folders' => json_encode(['inbox']), 'is_read' => 0, 'unique_id' => uniqid(), 'message_id' => uniqid().'@t', 'created_at' => now()->subHour(), 'updated_at' => now()]);

    expect(app(SalesCalls::class)->counterpart('Discovery Call between BlackSync and Linwood Burns'))->toBe('Linwood Burns')
        ->and(app(SalesCalls::class)->counterpart('Appointment booked: Linwood Burns'))->toBe('Linwood Burns');

    $this->get(route('admin.workspace.conversations.index', ['channel' => 'sales']))->assertOk()->assertSee('From your email')->assertSee('Lenny Fixture')
        ->assertSee('Lenny wants open house follow-up', false)->assertSee('app.bubbles.example');

    $this->post(route('admin.workspace.sales_calls.store'), ['person_id' => $person->id, 'source_email_id' => $email, 'result' => 'follow_up'])->assertRedirect();
    $this->get(route('admin.workspace.conversations.index', ['channel' => 'sales']))->assertDontSee('Lenny wants open house follow-up');
});

it('attaches the source email and related bookings to the contact when a call is logged from email', function () {
    [$org, $person] = scLead();
    $this->actingAs(getDefaultAdmin(), 'user');
    $mk = fn ($subject, $from) => DB::table('emails')->insertGetId(['subject' => $subject, 'source' => 'email', 'name' => $from, 'reply' => '<p>x</p>', 'from' => json_encode(['n@x.example']),
        'folders' => json_encode(['inbox']), 'is_read' => 0, 'unique_id' => uniqid(), 'message_id' => uniqid().'@t', 'created_at' => now()->subHours(2), 'updated_at' => now()]);
    $recap = $mk('Full summary — Discovery Call between BlackSync and Lenny Fixture', 'Bubbles Notetaker');
    $booking = $mk('Discovery Call between BlackSync and Lenny Fixture', 'Cal.com');
    $other = $mk('Weekly newsletter', 'Someone');

    $this->post(route('admin.workspace.sales_calls.store'), ['person_id' => $person->id, 'source_email_id' => $recap, 'result' => 'follow_up'])->assertRedirect();
    expect(DB::table('emails')->whereIn('id', [$recap, $booking])->pluck('person_id')->unique()->all())->toBe([$person->id])
        ->and(DB::table('emails')->where('id', $other)->value('person_id'))->toBeNull();
    $this->get(route('admin.workspace.leads.view', $org->id))->assertOk()->assertSee('Discovery Call between BlackSync and Lenny Fixture');
});

it('keeps a grouped business profile on the lead', function () {
    [$org] = scLead();
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.leads.view', $org->id))->assertOk()->assertSee('About this lead')->assertSee('Nothing filled in yet');
    $this->post(route('admin.workspace.operations.profile', $org->id), ['lifecycle' => 'prospect', 'brokerage' => 'RE/MAX Fixture', 'current_crm' => 'Follow Up Boss',
        'database_size' => '~33,000 contacts', 'competitors' => 'Halo', 'availability' => 'Admin 8 AM–noon; appointments from 1 PM', 'next_action' => 'Send demo agent'])->assertRedirect();
    $this->get(route('admin.workspace.leads.view', $org->id))->assertOk()->assertSee('Tools &amp; leads', false)->assertSee('Follow Up Boss')->assertSee('~33,000 contacts')
        ->assertSee('Also looking at')->assertSee('Halo')->assertSee('Send demo agent');
});

it('lists sales calls whatever way their JSON was written and hides the email suggestion once the contact has one', function () {
    [$org, $person] = scLead();
    $this->actingAs(getDefaultAdmin(), 'user');
    $id = DB::table('activities')->insertGetId(['type' => 'call', 'title' => 'Discovery call with Lenny', 'comment' => 'Spaced JSON', 'is_done' => 1, 'user_id' => getDefaultAdmin()->id,
        'schedule_from' => now()->subHour(), 'schedule_to' => now(), 'additional' => json_encode(['sales_call' => true, 'result' => 'follow_up'], JSON_PRETTY_PRINT), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('person_activities')->insert(['person_id' => $person->id, 'activity_id' => $id]);
    DB::table('emails')->insert(['subject' => 'Discovery Call between BlackSync and Lenny Fixture', 'source' => 'email', 'name' => 'Cal.com', 'reply' => '<p>Booked</p>', 'from' => json_encode(['c@x.example']),
        'folders' => json_encode(['inbox']), 'is_read' => 0, 'unique_id' => uniqid(), 'message_id' => uniqid().'@t', 'created_at' => now()->subHours(20), 'updated_at' => now()]);

    $this->get(route('admin.workspace.conversations.index', ['channel' => 'sales', 'result' => 'follow_up']))->assertOk()->assertSee('Discovery call with Lenny')->assertDontSee('data-sc-prefill="', false);
    expect(app(SalesCalls::class)->suggestions(DB::table('emails'))->pluck('who')->all())->not->toContain('Lenny Fixture');
    $this->putJson(route('admin.workspace.sales_calls.update', $id), ['result' => 'closed'])->assertOk();
});

it('gives the lead a sales calls tab and the drawer section shortcuts', function () {
    [$org, $person] = scLead();
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->post(route('admin.workspace.sales_calls.store'), ['person_id' => $person->id, 'title' => 'Pilot pitch to Lenny', 'result' => 'closed'])->assertRedirect();
    $this->get(route('admin.workspace.leads.view', $org->id))->assertOk()
        ->assertSee('data-ws-tab="sales"', false)->assertSee('data-ws-panel-tab="sales"', false)->assertSee('Pilot pitch to Lenny');
});

it('groups the More menu with a page filter', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.conversations.index'))->assertOk()
        ->assertSee('data-cw-more-filter', false)->assertSee('Customers &amp; sales', false)->assertSee('AI &amp; automation', false)->assertSee('ChatGPT &amp; Claude', false);
});

it('scores sales calls from buying signals and shows them as cards with the breakdown', function () {
    [$org] = scLead();
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->post(route('admin.workspace.sales_calls.store'), ['organization_id' => $org->id, 'title' => 'Hot discovery', 'result' => 'follow_up',
        'notes' => "He's the team lead and owner. Very interested, they keep missing calls from Zillow leads. Budget is about \$500 a month. Wants to start this week. Demo on Friday is booked."]);
    $this->post(route('admin.workspace.sales_calls.store'), ['organization_id' => $org->id, 'title' => 'Cold discovery', 'result' => 'not_closed', 'notes' => 'Not interested right now.']);
    $hot = DB::table('activities')->where('title', 'Hot discovery')->latest('id')->first();
    $score = json_decode($hot->additional, true)['score'];
    expect($score['value'])->toBeGreaterThanOrEqual(70)->and($score['band'][0])->toBe('Hot')
        ->and($score['signals']['budget']['level'])->toBe('strong')->and($score['signals']['next_step']['level'])->toBe('strong')
        ->and(json_decode(DB::table('activities')->where('title', 'Cold discovery')->latest('id')->value('additional'), true)['score']['value'])->toBeLessThanOrEqual(35);

    $this->get(route('admin.workspace.conversations.index', ['channel' => 'sales', 'sort' => 'score']))->assertOk()
        ->assertSee('sc-card', false)->assertSee('Why it scored', false)->assertSee('Decision maker')->assertSee('Highest score')
        ->assertSeeInOrder(['Hot discovery', 'Cold discovery']);
    $this->post(route('admin.workspace.sales_calls.score', $hot->id))->assertRedirect()->assertSessionHas('success');
});

it('plays audio inline and never sends people to BlackSync for a recording', function () {
    expect(CallRecords::audio('https://media.plivo.com/v1/Account/X/Recording/abc.mp3'))->not->toBeNull()
        ->and(CallRecords::audio('https://app.bubbles.example/r/meeting-123'))->toBeNull()
        ->and(CallRecords::audio('http://x.example/a.mp3'))->toBeNull();
    [$org, $person] = scLead();
    $id = DB::table('activities')->insertGetId(['title' => 'AI call', 'type' => 'call', 'is_done' => 1, 'user_id' => getDefaultAdmin()->id, 'comment' => 'BlackSync AI call: Interested',
        'additional' => json_encode(['external_id' => 'blacksync-call-x1', 'agent' => 'Mark', 'summary' => 'Talked about listing.', 'call_url' => 'https://blacksync.si/calls/x1', 'connected' => true,
            'transcript' => "Agent: Hey Josh\nCustomer: Hey"]), 'schedule_from' => now(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('workspace_organization_activities')->insert(['organization_id' => $org->id, 'activity_id' => $id]);
    DB::table('person_activities')->insert(['person_id' => $person->id, 'activity_id' => $id]);
    $this->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.leads.view', $org->id))->assertOk()
        ->assertDontSee('Play recording on BlackSync')->assertSee("hasn't shared the audio", false)->assertSee('ws-cc-side', false);
});

it('logs Fathom recaps on their own and matches them to the lead by company, email or name, skipping account and marketing mail', function () {
    Mail::fake();
    Http::preventStrayRequests();
    $now = now();
    $org = fn ($name) => DB::table('organizations')->insertGetId(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
    $person = fn ($name, $orgId, $email) => DB::table('persons')->insertGetId(['name' => $name, 'organization_id' => $orgId, 'emails' => json_encode([['value' => $email, 'label' => 'work']]), 'contact_numbers' => '[]', 'created_at' => $now, 'updated_at' => $now]);
    $pat = $person('Pat Fixture', $org('Lakeshore Fixture Lending'), 'pat@lending-fix.example');
    $robin = $person('Robin Example', $org('Northfield Fixture Advisors'), 'robin@advisors-fix.example');
    $casey = $person('Casey Sample', $org('Harborview Sample Group'), 'casey@harbor-fix.example');
    $mk = fn ($subject, $from, $html, $ago = 3) => DB::table('emails')->insertGetId(['subject' => $subject, 'source' => 'email', 'name' => $from, 'reply' => $html,
        'from' => json_encode(['no-reply@fathom.example']), 'reply_to' => json_encode([getDefaultAdmin()->email]), 'folders' => json_encode(['inbox']), 'is_read' => 0,
        'unique_id' => uniqid(), 'message_id' => uniqid().'@t', 'created_at' => now()->subHours($ago), 'updated_at' => now()]);
    $recap = '<h3>Meeting Purpose</h3><p>%s</p><h3>Key Takeaways</h3><ul><li>Wants a pilot.</li></ul><a href="https://fathom.example/share/abc">View Meeting</a>';
    $byCompany = $mk('Recap of your meeting with Lakeshore Fixture Lending', 'Fathom', sprintf($recap, 'Explore AI calling for the office.'));
    $byFuzzyCompany = $mk('Recap of your meeting with Fixture Advisors', 'Fathom', sprintf($recap, 'Pitch to a small team.'));
    $byName = $mk('Recap of your meeting with Harborview', 'Fathom', sprintf($recap, 'Casey Sample joined for the AI voice demo.'));
    $unmatched = $mk('Recap for "Impromptu Google Meet Meeting"', 'Fathom', sprintf($recap, 'Lead follow-up process.'));
    $ad = $mk('You said you\'d follow up. Did you?', 'Fathom', '<p>Premium makes sure that\'s never a question. Summary of plans and next steps.</p>');
    $booking = $mk('Discovery Call between BlackSync and Jordan Placeholder', 'Cal.com', '<p>Booked</p>');
    DB::table('emails')->where('id', $booking)->update(['from' => json_encode(['bookings@cal.example'])]);
    $apiKey = $mk('A new API key was created on your Cal.com account', 'Cal.com', '<p>Key created</p>');
    $before = DB::table('persons')->count();

    expect(app(SalesCalls::class)->importRecaps())->toBe(4)
        ->and(app(SalesCalls::class)->importRecaps())->toBe(0);

    $logged = SalesCalls::query()->get()->filter(fn ($a) => in_array((int) (SalesCalls::extra($a)['source_email_id'] ?? 0), [$byCompany, $byFuzzyCompany, $byName, $unmatched], true))
        ->keyBy(fn ($a) => (int) SalesCalls::extra($a)['source_email_id']);
    $on = fn ($emailId) => DB::table('person_activities')->where('activity_id', $logged[$emailId]->id)->value('person_id');
    expect($logged)->toHaveCount(4)
        ->and($on($byCompany))->toBe($pat)
        ->and($on($byFuzzyCompany))->toBe($robin)
        ->and($on($byName))->toBe($casey)
        ->and($on($unmatched))->toBeNull()
        ->and(SalesCalls::extra($logged[$byCompany])['recording_url'])->toBe('https://fathom.example/share/abc')
        ->and($logged[$byCompany]->comment)->toContain('Explore AI calling')
        ->and(SalesCalls::extra($logged[$byCompany])['auto_logged'])->toBeTrue()
        ->and(DB::table('persons')->count())->toBe($before);

    $suggested = app(SalesCalls::class)->suggestions(app(EmailRepository::class)->getModel()->newQuery()->whereNull('parent_id'))->pluck('email_id');
    expect($suggested)->toContain($booking)->not->toContain($ad)->not->toContain($apiKey)->not->toContain($byCompany);
    Mail::assertNothingSent();
});

it('pairs a recap with the call booked just before it when the company name fits several leads, drops note-taker ads, and links unmatched calls later', function () {
    Mail::fake();
    $now = now();
    $org = fn ($name) => DB::table('organizations')->insertGetId(['name' => $name, 'created_at' => $now, 'updated_at' => $now]);
    $person = fn ($name, $orgId) => DB::table('persons')->insertGetId(['name' => $name, 'organization_id' => $orgId, 'emails' => '[]', 'contact_numbers' => '[]', 'created_at' => $now, 'updated_at' => $now]);
    $person('Other Fixtureperson', $org('Ridgeline Fixture Lending West'));
    $sam = $person('Sam Bookedfix', $org('Ridgeline Fixture Lending'));
    $mk = fn ($subject, $from, $html, $hoursAgo) => DB::table('emails')->insertGetId(['subject' => $subject, 'source' => 'email', 'name' => $from, 'reply' => $html,
        'from' => json_encode(['n@x.example']), 'folders' => json_encode(['inbox']), 'is_read' => 0, 'unique_id' => uniqid(), 'message_id' => uniqid().'@t',
        'created_at' => now()->subHours($hoursAgo), 'updated_at' => now()]);
    $recap = '<h3>Meeting Purpose</h3><p>Explore outreach.</p><h3>Key Takeaways</h3><ul><li>Pilot.</li></ul>';
    $mk('Discovery Call between BlackSync and Sam Bookedfix', 'Cal.com', '<p>Booked</p>', 5);
    $paired = $mk('Recap of your meeting with Ridgeline Fixture Lending', 'Fathom', $recap, 3);
    $ad = $mk("You've hit 3 free plan limits this month", 'Fathom', '<p>Get summaries and action items back.</p>', 2);
    $orphan = $mk('Recap of your meeting with Quarryfix', 'Fathom', $recap, 4);

    expect(app(SalesCalls::class)->importRecaps())->toBe(2);
    $call = fn ($emailId) => SalesCalls::query()->get()->first(fn ($a) => (int) (SalesCalls::extra($a)['source_email_id'] ?? 0) === $emailId);
    expect(DB::table('person_activities')->where('activity_id', $call($paired)->id)->value('person_id'))->toBe($sam)
        ->and($call($ad))->toBeNull()
        ->and(DB::table('person_activities')->where('activity_id', $call($orphan)->id)->exists())->toBeFalse();

    // The contact gets added later: the next run links the call it already logged.
    $quinn = $person('Quinn Laterfix', $org('Quarryfix'));
    expect(app(SalesCalls::class)->importRecaps())->toBe(1)
        ->and(DB::table('person_activities')->where('activity_id', $call($orphan)->id)->value('person_id'))->toBe($quinn);

    $suggested = app(SalesCalls::class)->suggestions(app(EmailRepository::class)->getModel()->newQuery()->whereNull('parent_id'))->pluck('email_id');
    expect($suggested)->not->toContain($ad);
    Mail::assertNothingSent();
});
