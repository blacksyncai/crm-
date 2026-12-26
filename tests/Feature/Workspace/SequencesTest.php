<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Pipeline;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Platform\Sequences;
use Webkul\Workspace\Services\Connections;

uses(DatabaseTransactions::class);

/** Fictional lead, made-up numbers and addresses; Twilio and Gmail are faked. */
function fuSetup(): array
{
    DB::table('workspace_records')->whereIn('kind', [Sequences::KIND, Sequences::RUN])->delete();
    Connection::where('kind', 'settings')->where('provider', 'twilio')->delete();
    app(Connections::class)->saveSettings('twilio', ['account_sid' => 'AC'.str_repeat('0b', 16), 'auth_token' => 'test-token-0123456789', 'from_number' => '+13135550100']);
    $user = getDefaultAdmin();
    Connection::where('kind', 'mailbox')->where('user_id', $user->id)->delete();
    Connection::create(['user_id' => $user->id, 'kind' => 'mailbox', 'provider' => 'google', 'address' => 'me@fixture.test', 'status' => 'connected', 'credentials' => ['access_token' => 'fake', 'expires_at' => time() + 3600]]);
    $company = Organization::create(['name' => 'Follow Co', 'user_id' => $user->id]);
    $person = Person::create(['name' => 'Robin Example', 'organization_id' => $company->id, 'user_id' => $user->id, 'emails' => [['value' => 'robin@fixture.test', 'label' => 'work']], 'contact_numbers' => [['value' => '+13135550188', 'label' => 'work']]]);
    Http::fake([
        '*/Messages.json' => Http::response(['sid' => 'SM'.str_repeat('d', 32), 'status' => 'queued'], 201),
        'gmail.googleapis.com/*' => Http::response(['id' => 'gmail-1']),
    ]);

    return [$user, $company, $person];
}

function fuSteps(): array
{
    return [
        ['type' => 'sms', 'wait_days' => 0, 'wait_hours' => 0, 'body' => 'Hi {first_name}, this is {my_first_name}. Reply STOP to opt out.'],
        ['type' => 'email', 'wait_days' => 1, 'wait_hours' => 0, 'subject' => 'Hello {first_name}', 'body' => 'Following up with {company}.'],
        ['type' => 'task', 'wait_days' => 2, 'wait_hours' => 0, 'body' => 'Call {first_name}'],
    ];
}

/** Pretend it is 10am in the workspace's zone so the sending window is open. */
function fuDaytime(int $plusDays = 0): void
{
    test()->travelTo(now(config('workspace.timezone.default'))->startOfDay()->addDays($plusDays)->setTime(10, 0)->utc());
}

it('starts as a draft, then sends a text, an email and makes a task on schedule', function () {
    [$user, $company] = fuSetup();
    fuDaytime();
    test()->actingAs($user, 'user')->post(route('admin.workspace.sequences.store'), ['title' => 'New lead', 'steps' => fuSteps()])->assertSessionHasNoErrors();
    $sequence = app(Sequences::class)->all()->first();
    expect($sequence->status)->toBe('draft');

    // Drafts can't take leads.
    test()->post(route('admin.workspace.sequences.enroll', $company->id), ['sequence_id' => $sequence->id])->assertSessionHasErrors('sequence_id');

    test()->post(route('admin.workspace.sequences.status', $sequence->id), ['status' => 'active']);
    test()->post(route('admin.workspace.sequences.enroll', $company->id), ['sequence_id' => $sequence->id])->assertSessionHasNoErrors();
    $engine = app(Sequences::class);

    expect($engine->tick())->toBe(1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/Messages.json') && $r['To'] === '+13135550188' && str_starts_with($r['Body'], 'Hi Robin, this is '));
    expect($engine->tick())->toBe(0); // Email waits a day.

    fuDaytime(1);
    $engine->tick();
    Http::assertSent(fn ($r) => str_contains($r->url(), 'gmail.googleapis.com'));
    expect(DB::table('emails')->where('subject', 'Hello Robin')->exists())->toBeTrue();

    fuDaytime(3);
    $engine->tick();
    $run = $engine->runsFor($company->id)->first();
    expect($run->status)->toBe('done')->and(DB::table('activities')->where('title', 'Call Robin')->exists())->toBeTrue();
});

it('stops when the lead replies, and waits for daytime before texting', function () {
    [$user, $company] = fuSetup();
    $engine = app(Sequences::class);
    $id = $engine->save(null, ['title' => 'Nurture', 'steps' => fuSteps()], $user->id);
    $engine->setStatus($id, 'active');

    test()->travelTo(now(config('workspace.timezone.default'))->startOfDay()->setTime(23, 0)->utc());
    $engine->enroll($id, $company->id, $user->id);
    $engine->tick();
    Http::assertNothingSent();
    expect($engine->runsFor($company->id)->first()->status)->toBe('active');

    fuDaytime(1);
    DB::table('workspace_communications')->insert(['organization_id' => $company->id, 'user_id' => $user->id, 'kind' => 'sms', 'direction' => 'incoming', 'status' => 'received', 'from_number' => '+13135550188', 'to_number' => '+13135550100', 'body' => 'Yes call me', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $engine->tick();
    Http::assertNothingSent();
    expect($engine->runsFor($company->id)->first())->status->toBe('stopped')->stop_reason->toBe('Replied by text');
});

it('never texts a do-not-contact number and requires STOP wording', function () {
    [$user, $company] = fuSetup();
    $engine = app(Sequences::class);
    expect(fn () => $engine->save(null, ['title' => 'Bad', 'steps' => [['type' => 'sms', 'body' => 'Hi there']]], $user->id))->toThrow(ValidationException::class);

    $id = $engine->save(null, ['title' => 'Ok', 'steps' => fuSteps()], $user->id);
    $engine->setStatus($id, 'active');
    DB::table('workspace_suppressions')->insert(['account_key' => 'crm', 'kind' => 'phone', 'value' => '+13135550188', 'reason' => 'Replied STOP by text', 'created_at' => now()]);
    fuDaytime();
    $engine->enroll($id, $company->id, $user->id);
    $engine->tick();
    Http::assertNothingSent();
    expect($engine->runsFor($company->id)->first()->stop_reason)->toContain('do-not-contact');
});

it('starts automatically when a deal lands in the trigger stage, once', function () {
    [$user, $company, $person] = fuSetup();
    $pipeline = Pipeline::create(['name' => 'Fu '.uniqid(), 'is_default' => 0, 'rotten_days' => 30]);
    $new = DB::table('lead_pipeline_stages')->insertGetId(['lead_pipeline_id' => $pipeline->id, 'code' => 'fu_'.uniqid(), 'name' => 'New', 'probability' => 10, 'sort_order' => 0]);
    $booked = DB::table('lead_pipeline_stages')->insertGetId(['lead_pipeline_id' => $pipeline->id, 'code' => 'fu_'.uniqid(), 'name' => 'Booked', 'probability' => 50, 'sort_order' => 1]);
    $engine = app(Sequences::class);
    $id = $engine->save(null, ['title' => 'Booked', 'trigger_stage_id' => $booked, 'steps' => fuSteps()], $user->id);
    $engine->setStatus($id, 'active');

    $deal = Lead::create(['title' => 'Fu deal', 'person_id' => $person->id, 'user_id' => $user->id, 'lead_value' => 0, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $new]);
    expect($engine->runsFor($company->id))->toHaveCount(0);
    $deal->update(['lead_pipeline_stage_id' => $booked]);
    $deal->update(['lead_pipeline_stage_id' => $new]);
    $deal->update(['lead_pipeline_stage_id' => $booked]);
    expect($engine->runsFor($company->id))->toHaveCount(1);
});

it('shows the follow-ups page and the builder', function () {
    [$user] = fuSetup();
    test()->actingAs($user, 'user')->get(route('admin.workspace.sequences.index'))->assertOk()->assertSee('No follow-ups yet');
    test()->get(route('admin.workspace.sequences.index', ['edit' => 'new']))->assertOk()->assertSee('Save as draft')->assertSee('Start automatically when a deal lands in');
});

it('won\'t turn on a follow-up whose texts or emails have nothing to send them', function () {
    [$user] = fuSetup();
    $engine = app(Sequences::class);
    $id = $engine->save(null, ['title' => 'Needs tools', 'steps' => fuSteps()], $user->id);
    Connection::where('kind', 'settings')->where('provider', 'twilio')->delete();

    test()->actingAs($user, 'user')->post(route('admin.workspace.sequences.status', $id), ['status' => 'active'])->assertSessionHasErrors('status');
    expect($engine->find($id)->status)->toBe('draft');

    app(Connections::class)->saveSettings('twilio', ['account_sid' => 'AC'.str_repeat('0b', 16), 'auth_token' => 'test-token-0123456789', 'from_number' => '+13135550100']);
    Connection::where('kind', 'mailbox')->where('user_id', $user->id)->delete();
    test()->post(route('admin.workspace.sequences.status', $id), ['status' => 'active'])->assertSessionHasErrors('status');

    Connection::create(['user_id' => $user->id, 'kind' => 'mailbox', 'provider' => 'google', 'address' => 'me@fixture.test', 'status' => 'connected', 'credentials' => ['access_token' => 'fake', 'expires_at' => time() + 3600]]);
    test()->post(route('admin.workspace.sequences.status', $id), ['status' => 'active'])->assertSessionHasNoErrors();
    expect($engine->find($id)->status)->toBe('active');
});
