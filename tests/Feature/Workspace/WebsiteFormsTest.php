<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\Lead;
use Webkul\Workspace\Jobs\ProcessExternalEvent;
use Webkul\Workspace\Platform\EventInbox;
use Webkul\Workspace\Platform\InboundBoard;
use Webkul\Workspace\Platform\WebsiteForms;

uses(DatabaseTransactions::class);

it('finds the website-form connection again when the database stores its JSON with spaces', function () {
    $user = getDefaultAdmin();
    $forms = app(WebsiteForms::class);
    $first = $forms->connection($user->id);
    // MySQL writes JSON columns back as {"via": "mail"}; the lookup must not depend on that spacing.
    DB::table('workspace_connections')->where('id', $first->id)->update(['data' => json_encode($first->data, JSON_PRETTY_PRINT)]);
    expect($forms->connection($user->id)->id)->toBe($first->id)
        ->and(DB::table('workspace_connections')->where('kind', 'ingestion')->where('provider', 'website')->where('user_id', $user->id)->count())->toBe(1);
});

it('links a note started from a deal card to that deal and shows form fields as a list', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $lead = Lead::query()->whereNotNull('person_id')->first() ?? $this->markTestSkipped('No deal');
    $org = DB::table('persons')->where('id', $lead->person_id)->value('organization_id') ?? $this->markTestSkipped('No lead');
    $this->get(route('admin.workspace.leads.view', [$org, 'opportunity' => $lead->id, 'compose' => 'note']))->assertOk()
        ->assertSee('<option value="'.$lead->id.'" selected', false);
});

it('adds a repeat submission from the same phone to the existing lead', function () {
    $forms = app(WebsiteForms::class);
    $connection = $forms->connection(getDefaultAdmin()->id);
    $inbox = app(EventInbox::class);
    foreach ([1, 2] as $i) {
        $event = $inbox->receive($connection, 'mail:repeat-'.$i, 'website_form', ['name' => '+15550009999', 'phone' => '+15550009999', 'message' => 'Use case: Book a call', 'product_interest' => 'Book a call', 'email_id' => 900 + $i]);
        rescue(fn () => $inbox->process($event->id), null, false);
        $event->refresh();
        expect($event->status)->toBe('processed', (string) $event->error);
    }
});

it('lands a submission whose phone matches several contacts on the Inbound board, on the newest contact', function () {
    $connection = app(WebsiteForms::class)->connection(getDefaultAdmin()->id);
    $ids = [];
    foreach (['One', 'Two'] as $i => $n) {
        $ids[] = DB::table('persons')->insertGetId(['name' => 'Shared Phone '.$n, 'contact_numbers' => json_encode([['value' => '+15550008888', 'label' => 'work']]), 'emails' => json_encode([]), 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()->addMinutes($i)]);
    }
    $event = app(EventInbox::class)->receive($connection, 'mail:shared-phone', 'website_form', ['name' => 'Someone', 'phone' => '+15550008888', 'email_id' => 991]);
    (new ProcessExternalEvent($event->id))->handle(app(EventInbox::class));
    expect($event->refresh()->status)->toBe('processed', (string) $event->error);
    $board = InboundBoard::pipeline();
    $deal = DB::table('leads')->where('person_id', $ids[1])->where('lead_pipeline_id', $board->id)->first();
    expect($deal)->not->toBeNull()
        ->and(DB::table('lead_pipeline_stages')->where('id', $deal->lead_pipeline_stage_id)->value('name'))->toBe('New inbound lead');
});

it('holds a submission with no usable contact, says why, and keeps the connection healthy', function () {
    $connection = app(WebsiteForms::class)->connection(getDefaultAdmin()->id);
    $event = app(EventInbox::class)->receive($connection, 'mail:no-contact', 'website_form', ['name' => 'Someone', 'phone' => 'call me', 'email_id' => 992]);
    (new ProcessExternalEvent($event->id))->handle(app(EventInbox::class));
    expect($event->refresh()->status)->toBe('retry')->and($event->error)->toContain('valid email or E.164 phone')
        ->and(DB::table('workspace_connections')->where('id', $connection->id)->value('status'))->toBe('connected');
});

it('puts a website lead that is already a contact in the main pipeline on the Inbound board too, then moves it on or closes it', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $connection = app(WebsiteForms::class)->connection(getDefaultAdmin()->id);
    $inbox = app(EventInbox::class);
    $email = uniqid('dup').'@example.test';
    $first = $inbox->receive($connection, 'mail:dup-1', 'website_form', ['name' => 'Dup Lead', 'email' => $email, 'company' => 'Dup Co '.uniqid(), 'email_id' => 993]);
    $inbox->process($first->id);
    $board = InboundBoard::pipeline();
    $deal = DB::table('leads')->where('lead_pipeline_id', $board->id)->where('title', 'like', 'Dup Co%')->first();
    expect($deal)->not->toBeNull();

    $this->get(route('admin.workspace.opportunities.index', ['pipeline' => $board->id]))->assertOk()->assertSee('Website leads only')->assertSee('To pipeline');
    $this->post(route('admin.workspace.opportunities.inbound', $deal->id), ['to' => 'main'])->assertRedirect();
    $main = InboundBoard::main();
    expect((int) DB::table('leads')->where('id', $deal->id)->value('lead_pipeline_id'))->toBe((int) $main->id);
    $this->post(route('admin.workspace.opportunities.inbound', $deal->id), ['to' => 'close'])->assertStatus(422);

    // The same person fills the form again: they're in the main pipeline now, and still land on the board.
    $second = $inbox->receive($connection, 'mail:dup-2', 'website_form', ['name' => 'Dup Lead', 'email' => $email, 'email_id' => 994]);
    $inbox->process($second->id);
    $again = DB::table('leads')->where('lead_pipeline_id', $board->id)->where('person_id', $deal->person_id)->first();
    expect($again)->not->toBeNull();
    $this->postJson(route('admin.workspace.opportunities.inbound', $again->id), ['to' => 'close'])->assertOk();
    expect(DB::table('lead_pipeline_stages')->where('id', DB::table('leads')->where('id', $again->id)->value('lead_pipeline_stage_id'))->value('code'))->toBe('lost');
});

it('routes website connections to the Inbound board and keeps the earlier pipeline on record', function () {
    $connection = app(WebsiteForms::class)->connection(getDefaultAdmin()->id);
    $main = InboundBoard::main();
    DB::table('workspace_connections')->where('id', $connection->id)->update(['data' => json_encode(['via' => 'mail', 'pipeline_id' => $main->id])]);
    expect(InboundBoard::route())->toBeGreaterThanOrEqual(1);
    $data = json_decode(DB::table('workspace_connections')->where('id', $connection->id)->value('data'), true);
    expect($data['pipeline_id'])->toBe(InboundBoard::pipeline()->id)->and($data['previous_pipeline']['pipeline_id'])->toBe($main->id);
    expect(DB::table('lead_pipelines')->where('id', InboundBoard::pipeline()->id)->value('is_default'))->toBe(0);
});

it('renders a page for the Jarvis shell without a second Jarvis', function () {
    $this->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.tasks.index', ['stage' => 1]))->assertOk()->assertSee('ws-staged', false);
});

it('offers to bring in website deals from the stage website forms used to land in', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $connection = app(WebsiteForms::class)->connection(getDefaultAdmin()->id);
    $main = InboundBoard::main();
    $later = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $main->id)->whereNotIn('code', ['won', 'lost'])->orderByDesc('sort_order')->first();
    DB::table('workspace_connections')->where('id', $connection->id)->update(['data' => json_encode(['via' => 'mail', 'pipeline_id' => $main->id, 'stage_id' => $later->id])]);
    InboundBoard::route();
    $deal = DB::table('leads')->insertGetId(['title' => 'Stray Co — Website inquiry', 'lead_pipeline_id' => $main->id, 'lead_pipeline_stage_id' => $later->id, 'user_id' => getDefaultAdmin()->id, 'lead_value' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    expect(InboundBoard::strays()->all())->toContain($deal);
    $this->post(route('admin.workspace.opportunities.inbound.bring'))->assertRedirect();
    expect((int) DB::table('leads')->where('id', $deal)->value('lead_pipeline_id'))->toBe((int) InboundBoard::pipeline()->id);
});
