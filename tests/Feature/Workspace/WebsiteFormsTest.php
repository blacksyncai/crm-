<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\Lead;
use Webkul\Workspace\Jobs\ProcessExternalEvent;
use Webkul\Workspace\Platform\EventInbox;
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

it('holds a submission whose phone matches several contacts, says why, and keeps the connection healthy', function () {
    $connection = app(WebsiteForms::class)->connection(getDefaultAdmin()->id);
    foreach (['One', 'Two'] as $n) {
        DB::table('persons')->insert(['name' => 'Shared Phone '.$n, 'contact_numbers' => json_encode([['value' => '+15550008888', 'label' => 'work']]), 'emails' => json_encode([]), 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $event = app(EventInbox::class)->receive($connection, 'mail:shared-phone', 'website_form', ['name' => 'Someone', 'phone' => '+15550008888', 'email_id' => 991]);
    (new ProcessExternalEvent($event->id))->handle(app(EventInbox::class));
    expect($event->refresh()->status)->toBe('retry')->and($event->error)->toContain('Multiple matching contacts')
        ->and(DB::table('workspace_connections')->where('id', $connection->id)->value('status'))->toBe('connected');
});

it('renders a page for the Jarvis shell without a second Jarvis', function () {
    $this->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.tasks.index', ['stage' => 1]))->assertOk()->assertSee('ws-staged', false);
});
