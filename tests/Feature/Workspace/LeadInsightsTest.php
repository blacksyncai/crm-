<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Platform\WebsiteForms;
use Webkul\Workspace\Services\EmailMemory;
use Webkul\Workspace\Services\LeadInsights;

uses(DatabaseTransactions::class);

function liMailbox(string $address = 'me@ourco.example.com'): int
{
    return DB::table('workspace_connections')->insertGetId(['user_id' => getDefaultAdmin()->id, 'kind' => 'mailbox', 'provider' => 'google', 'address' => $address, 'credentials' => '', 'status' => 'connected', 'created_at' => now(), 'updated_at' => now()]);
}

function liMail(int $mailbox, array $from, string $subject, string $body, array $to = [], array $folders = ['inbox'], int $daysAgo = 1, ?string $name = null): int
{
    $at = now()->subDays($daysAgo);
    $email = DB::table('emails')->insertGetId(['subject' => $subject, 'source' => 'email', 'name' => $name ?? $from[0], 'reply' => $body, 'from' => json_encode($from), 'reply_to' => json_encode($to), 'folders' => json_encode($folders), 'is_read' => 0, 'unique_id' => uniqid(), 'message_id' => uniqid('<m').'@x>', 'created_at' => $at, 'updated_at' => $at]);
    DB::table('workspace_mail_links')->insert(['connection_id' => $mailbox, 'email_id' => $email, 'remote_id' => uniqid(), 'remote_thread_id' => 't'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

    return $email;
}

function web3formsHtml(array $fields): string
{
    $rows = collect($fields)->map(fn ($v, $k) => "<div><div> {$k} </div><div> {$v} </div></div>")->implode(' ');

    return '<span class="preheader">Form Submission Data from your website.</span><p>Hello, <br> <br> A new form has been submitted on your website. Details below.</p> <br> <div>'.$rows.'</div><div class="footer">Visitor IP: 1.2.3.4. <a href="https://app.web3forms.com/mark-spam">Report Spam</a>.</div>';
}

it('reads Web3Forms notification emails in every format they come in', function () {
    $forms = app(WebsiteForms::class);

    $html = $forms->parse(web3formsHtml(['Name' => 'Rita Realtor', 'Email' => 'rita@rita-homes.example.com', 'Phone' => '(305) 555-0142', 'Company' => 'Rita Homes', 'Industry' => 'Real Estate', 'UseCase' => 'Book a call', 'Message' => 'Need help with<br>old leads', 'FormType' => 'lead']));
    expect($html)->toMatchArray(['name' => 'Rita Realtor', 'email' => 'rita@rita-homes.example.com', 'phone' => '+13055550142', 'company' => 'Rita Homes', 'product_interest' => 'Book a call', 'skip' => null])
        ->and($html['message'])->toContain('Use case: Book a call')->toContain("Need help with\nold leads");

    $plain = $forms->parse('name : 772-828-5169<br> phone : 772-828-5169<br> industry : Real Estate<br> useCase : Book a call<br> source : blacksync.ai<br> formType : lead');
    expect($plain)->toMatchArray(['phone' => '+17728285169', 'name' => '+17728285169', 'skip' => null]);

    $lines = $forms->parse('Details below.<br><br>Name<br>Jon Rowe<br>Email<br>jon@myac.example.com<br>Company<br>My AC Guy<br>UseCase<br>Free trial signup<br>Visitor IP: 2600::1');
    expect($lines)->toMatchArray(['name' => 'Jon Rowe', 'email' => 'jon@myac.example.com', 'company' => 'My AC Guy']);

    expect($forms->parse(web3formsHtml(['Name' => 'Dev Applicant', 'Email' => 'dev@example.com', 'Company' => 'Job Application — Software Engineer', 'UseCase' => 'Careers: Software Engineer']))['skip'])->toBe('Job application')
        ->and($forms->parse(web3formsHtml(['Name' => 's', 'Phone' => '7349164']))['skip'])->toBe('No valid email or phone')
        ->and($forms->parse('<p>Welcome to Web3Forms</p>'))->toBeNull();
});

it('adds new website-form emails as inbound leads and keeps older ones for review', function () {
    $admin = getDefaultAdmin();
    $mailbox = liMailbox();
    $forms = app(WebsiteForms::class);
    $old = liMail($mailbox, ['notify@web3forms.com'], 'New lead lead — Old Olga', web3formsHtml(['Name' => 'Old Olga', 'Email' => 'olga@olga-co.example.com', 'Company' => 'Olga Co Test']), ['me@ourco.example.com'], ['inbox'], 10);
    $forms->connection($admin->id); // switched on now: only what arrives from here on goes in by itself
    $this->travel(1)->minutes();
    $new = liMail($mailbox, ['notify@web3forms.com'], 'New lead lead — Nina New', web3formsHtml(['Name' => 'Nina New', 'Email' => 'nina@nina-co.example.com', 'Phone' => '+14155550199', 'Company' => 'Nina Co Test', 'UseCase' => 'Book a call']), ['me@ourco.example.com'], ['inbox'], 0);
    DB::table('emails')->where('id', $new)->update(['created_at' => now()]);

    expect($forms->import())->toMatchArray(['added' => 1, 'failed' => 0]);
    $nina = Organization::query()->where('name', 'Nina Co Test')->firstOrFail();
    expect(Person::query()->where('organization_id', $nina->id)->value('name'))->toBe('Nina New')
        ->and(DB::table('workspace_attribution_events as e')->join('workspace_acquisition_sources as s', 's.id', '=', 'e.source_id')->where('e.organization_id', $nina->id)->value('s.code'))->toBe('website')
        ->and(Organization::query()->where('name', 'Olga Co Test')->exists())->toBeFalse();
    expect($forms->import())->toMatchArray(['added' => 0]); // nothing twice

    $page = $this->actingAs($admin, 'user')->get(route('admin.workspace.operations.ingestion'))->assertOk();
    $page->assertSee('Website leads (Web3Forms)')->assertSee('Old Olga')->assertSee('In the CRM');
    $this->post(route('admin.workspace.operations.ingestion.website'), ['email_ids' => [$old]])->assertRedirect()->assertSessionHas('success', '1 website lead added.');
    expect(Organization::query()->where('name', 'Olga Co Test')->exists())->toBeTrue();

    app(LeadInsights::class)->refresh($nina->fresh('persons'));
    expect(DB::table('workspace_lead_profiles')->where('organization_id', $nina->id)->value('channel'))->toBe('inbound');
    $this->get(route('admin.workspace.leads.index', ['channel' => 'inbound']))->assertOk()->assertSee('Nina Co Test');
    $this->get(route('admin.workspace.leads.index', ['channel' => 'outbound']))->assertOk()->assertDontSee('Nina Co Test');
});

it('remembers the email history of a lead by address, company domain and name, and suggests the stage it shows', function () {
    $admin = getDefaultAdmin();
    $mailbox = liMailbox();
    $org = Organization::query()->create(['name' => 'Acme Memory Test', 'user_id' => $admin->id]);
    $person = Person::query()->create(['name' => 'Ada Acme', 'organization_id' => $org->id, 'user_id' => $admin->id, 'emails' => [['value' => 'ada@acme-memory.example.com', 'label' => 'work']]]);
    liMail($mailbox, ['me@ourco.example.com'], 'Intro: AI calling for Acme', '<p>Hi Ada, worth a chat?</p>', ['ada@acme-memory.example.com'], ['sent'], 30);
    liMail($mailbox, ['bo@acme-memory.example.com'], 'Re: Intro: AI calling for Acme', '<p>Ada passed this to me. Can you do Tuesday?</p>', ['me@ourco.example.com'], ['inbox'], 20, 'Bo Acme');
    liMail($mailbox, ['ada@acme-memory.example.com'], 'Accepted: Discovery call @ Tue', 'Ada has accepted this invitation.', ['me@ourco.example.com'], ['inbox'], 18);
    liMail($mailbox, ['other@elsewhere.example.com'], 'Unrelated', 'Not them', ['me@ourco.example.com'], ['inbox'], 5);

    $memory = app(EmailMemory::class)->build($org->fresh('persons'), [$admin->id]);
    expect($memory['facts'])->toMatchArray(['emails' => 3, 'from_them' => 1, 'from_us' => 1, 'waiting_on_us' => false])
        ->and($memory['facts']['first']['direction'])->toBe('out')
        ->and($memory['facts']['first_reply']['who'])->toBe('Bo Acme')
        ->and($memory['facts']['accepted_invite'])->not->toBeNull()
        ->and($memory['summary'])->toContain('We reached out first')->toContain('They first replied');

    $pipeline = DB::table('lead_pipelines')->insertGetId(['name' => 'Memory Test Pipeline', 'is_default' => 0, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
    $stages = collect(['New Prospect', 'Contacted', 'Engaged', 'Discovery Booked', 'Won', 'Lost'])->mapWithKeys(fn ($name, $i) => [$name => DB::table('lead_pipeline_stages')->insertGetId(['lead_pipeline_id' => $pipeline, 'code' => in_array($name, ['Won', 'Lost']) ? strtolower($name) : 'memtest_'.$i, 'name' => $name, 'probability' => 10, 'sort_order' => $i])]);
    $deal = DB::table('leads')->insertGetId(['title' => 'Acme pilot', 'lead_value' => 1000, 'status' => 1, 'person_id' => $person->id, 'user_id' => $admin->id, 'lead_pipeline_id' => $pipeline, 'lead_pipeline_stage_id' => $stages['New Prospect'], 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

    $fresh = app(LeadInsights::class)->refresh($org->fresh('persons'));
    expect($fresh['suggestions'][0])->toMatchArray(['deal_id' => $deal, 'to_stage' => 'Discovery Booked', 'reason' => 'Meeting booked'])
        ->and(DB::table('workspace_lead_profiles')->where('organization_id', $org->id)->value('channel'))->toBe('outbound');

    $this->actingAs($admin, 'user')->get(route('admin.workspace.opportunities.suggestions'))->assertOk()
        ->assertSee('Acme Memory Test')->assertSee('Discovery Booked')->assertSee('They accepted a meeting');
    $this->get(route('admin.workspace.leads.view', $org->id))->assertOk()->assertSee('Email memory')->assertSee('We reached out first')->assertSee('Suggested stage');

    // Nothing moves without an explicit approval.
    $this->post(route('admin.workspace.opportunities.suggestions.apply'), ['deal_ids' => [$deal]])->assertSessionHasErrors('confirmed');
    expect(DB::table('leads')->where('id', $deal)->value('lead_pipeline_stage_id'))->toBe($stages['New Prospect']);
    $this->post(route('admin.workspace.opportunities.suggestions.apply'), ['deal_ids' => [$deal], 'confirmed' => 1])->assertRedirect()->assertSessionHas('success', 'Moved 1 deal.');
    expect(DB::table('leads')->where('id', $deal)->value('lead_pipeline_stage_id'))->toBe($stages['Discovery Booked']);
    $this->get(route('admin.workspace.opportunities.suggestions'))->assertOk()->assertDontSee('Acme pilot');
});

it('lets a person dismiss a suggestion, and never suggests moving a won deal or moving backwards', function () {
    $admin = getDefaultAdmin();
    $mailbox = liMailbox();
    $org = Organization::query()->create(['name' => 'Dismiss Test Co', 'user_id' => $admin->id]);
    $person = Person::query()->create(['name' => 'Di Smiss', 'organization_id' => $org->id, 'user_id' => $admin->id, 'emails' => [['value' => 'di@dismiss.example.com', 'label' => 'work']]]);
    liMail($mailbox, ['me@ourco.example.com'], 'Hello', 'Hi', ['di@dismiss.example.com'], ['sent'], 9);
    liMail($mailbox, ['di@dismiss.example.com'], 'Re: Hello', 'Tell me more?', ['me@ourco.example.com'], ['inbox'], 8);
    $pipeline = DB::table('lead_pipelines')->insertGetId(['name' => 'Dismiss Pipeline', 'is_default' => 0, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
    $stage = fn ($name, $code, $i) => DB::table('lead_pipeline_stages')->insertGetId(['lead_pipeline_id' => $pipeline, 'code' => $code, 'name' => $name, 'probability' => 10, 'sort_order' => $i]);
    $new = $stage('New Prospect', 'dis_new', 1);
    $stage('Engaged', 'dis_eng', 2);
    $proposal = $stage('Proposal Sent', 'dis_prop', 3);
    $won = $stage('Won', 'won', 4);
    $deal = fn ($stageId) => DB::table('leads')->insertGetId(['title' => 'Deal '.$stageId, 'lead_value' => 1, 'status' => 1, 'person_id' => $person->id, 'user_id' => $admin->id, 'lead_pipeline_id' => $pipeline, 'lead_pipeline_stage_id' => $stageId, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    $open = $deal($new);
    $deal($proposal);
    $deal($won);

    $memory = app(LeadInsights::class)->refresh($org->fresh('persons'));
    expect(collect($memory['suggestions'])->pluck('deal_id')->all())->toBe([$open])->and($memory['suggestions'][0]['to_stage'])->toBe('Engaged');

    $this->actingAs($admin, 'user')->postJson(route('admin.workspace.opportunities.suggestions.dismiss', $open))->assertOk();
    expect(app(LeadInsights::class)->refresh($org->fresh('persons'))['suggestions'])->toBe([]);
});
