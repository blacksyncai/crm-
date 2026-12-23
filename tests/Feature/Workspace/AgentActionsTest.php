<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Workspace\Ai\AgentActions;
use Webkul\Workspace\Ai\AgentBrain;
use Webkul\Workspace\Ai\AgentInsights;
use Webkul\Workspace\Ai\Mistral;

beforeEach(function () {
    Http::preventStrayRequests();
    test()->withoutMiddleware(ThrottleRequests::class);
    app()->instance(Mistral::class, new class extends Mistral
    {
        public function configured(): bool
        {
            return false;
        }
    });
});

afterEach(function () {
    $orgs = Organization::query()->where('name', 'like', 'AJ %')->pluck('id');
    $people = Person::query()->whereIn('organization_id', $orgs)->pluck('id');
    $acts = DB::table('workspace_organization_activities')->whereIn('organization_id', $orgs)->pluck('activity_id')
        ->merge(DB::table('person_activities')->whereIn('person_id', $people)->pluck('activity_id'))
        ->merge(Activity::query()->where('title', 'like', 'AJ %')->pluck('id'));
    DB::table('workspace_task_states')->whereIn('activity_id', $acts)->delete();
    DB::table('workspace_organization_activities')->whereIn('activity_id', $acts)->delete();
    Activity::query()->whereIn('id', $acts)->delete();
    Lead::query()->whereIn('person_id', $people)->delete();
    Person::query()->whereIn('id', $people)->delete();
    DB::table('workspace_organization_statuses')->whereIn('organization_id', $orgs)->delete();
    Organization::query()->whereIn('id', $orgs)->delete();
});

function ajLead(): Organization
{
    $org = Organization::create(['name' => 'AJ Harbor Dental '.uniqid(), 'user_id' => getDefaultAdmin()->id]);
    Person::create(['name' => 'AJ Dana Pierce', 'emails' => [['value' => 'old@example.test', 'label' => 'work']], 'contact_numbers' => [], 'organization_id' => $org->id, 'user_id' => getDefaultAdmin()->id]);

    return $org;
}

function act(string $action, array $fields, ?Organization $org = null)
{
    return test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.act'), ['action' => $action, 'organization_id' => $org?->id, 'fields' => $fields]);
}

it('proposes a change and saves nothing until it is confirmed', function () {
    $org = ajLead();
    $before = [Activity::query()->count(), Organization::query()->count(), Lead::query()->count()];

    foreach (['add a note to '.$org->name.': wants a quote by Friday', 'log a call with '.$org->name.', they want pricing', 'create a deal for '.$org->name.' worth 12k', 'add a new lead called AJ Northwind Labs'] as $message) {
        $data = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => $message])->assertOk()->json();
        expect($data['type'])->toBe('action')->and($data['proposal']['fields'])->not->toBeEmpty();
    }

    expect([Activity::query()->count(), Organization::query()->count(), Lead::query()->count()])->toBe($before);
});

it('fills the form from the wording', function () {
    $org = ajLead();
    $p = app(AgentActions::class)->propose('create_deal', ['value' => '12k'], $org, 'create a deal');
    $fields = collect($p['fields'])->pluck('value', 'name');
    expect($fields['value'])->toBe('12000')->and($fields['person_id'])->not->toBe('');

    $note = app(AgentActions::class)->propose('add_note', [], $org, 'add a note to them: wants a quote by Friday');
    expect($note['fields'][0]['value'])->toContain('wants a quote by Friday');

    $call = fn (string $text) => collect(app(AgentActions::class)->propose('log_call', ['direction' => 'inbound'], $org, $text)['fields'])->pluck('value', 'name')['direction'];
    expect($call('log a call with them, wants pricing'))->toBe('outbound')->and($call('Dana called me back about pricing'))->toBe('inbound');

    expect(AgentActions::guess('I just spoke with Dana, she wants a demo'))->toBe('log_call')
        ->and(AgentActions::guess('move the Harbor deal to negotiation'))->toBe('update_deal')
        ->and(AgentActions::guess('change Dana\'s email to new@example.test'))->toBe('update_contact');
});

it('creates a lead with its contact and deal on confirm', function () {
    act('create_lead', ['name' => 'AJ Northwind Labs', 'contact_name' => 'AJ Sam Lee', 'contact_email' => 'sam@example.test', 'contact_phone' => '', 'deal_title' => 'AJ Northwind pilot', 'deal_value' => '5000'])->assertOk()->assertJsonPath('ok', true);

    $org = Organization::query()->where('name', 'AJ Northwind Labs')->firstOrFail();
    $person = Person::query()->where('organization_id', $org->id)->firstOrFail();
    expect($person->emails[0]['value'])->toBe('sam@example.test')
        ->and((float) Lead::query()->where('person_id', $person->id)->value('lead_value'))->toBe(5000.0);
});

it('adds notes, logs calls and schedules follow-ups on the lead', function () {
    $org = ajLead();
    $dana = $org->persons()->first();
    act('add_note', ['note' => 'Wants a quote by Friday'], $org)->assertOk();
    act('log_call', ['person_id' => (string) $dana->id, 'direction' => 'outbound', 'summary' => 'Asked about pricing'], $org)->assertOk();
    act('schedule_follow_up', ['kind' => 'task', 'title' => 'AJ Send pricing', 'date' => now()->addDays(2)->toDateString(), 'time' => ''], $org)->assertOk();
    act('schedule_follow_up', ['kind' => 'meeting', 'title' => 'AJ Walkthrough', 'date' => now()->addDays(3)->toDateString(), 'time' => '10:30'], $org)->assertOk();

    $ids = DB::table('workspace_organization_activities')->where('organization_id', $org->id)->pluck('activity_id');
    $acts = Activity::query()->whereIn('id', $ids)->get()->keyBy('type');
    expect($acts->keys()->sort()->values()->all())->toBe(['call', 'lunch', 'meeting', 'note'])
        ->and($acts['call']->is_done)->toBe(1)
        ->and($acts['call']->persons->pluck('id')->all())->toBe([$dana->id])
        ->and($acts['meeting']->schedule_from->format('H:i'))->toBe('10:30')
        ->and(DB::table('workspace_task_states')->where('activity_id', $acts['lunch']->id)->value('status'))->toBe('todo');
});

it('updates a contact without losing their old email or owner', function () {
    $org = ajLead();
    $dana = $org->persons()->first();
    act('update_contact', ['person_id' => (string) $dana->id, 'email' => 'new@example.test', 'phone' => '+1 555 0100', 'job_title' => 'Office manager'], $org)->assertOk();

    $dana->refresh();
    expect(collect($dana->emails)->pluck('value')->all())->toBe(['new@example.test', 'old@example.test'])
        ->and($dana->contact_numbers[0]['value'])->toBe('+1 555 0100')
        ->and($dana->job_title)->toBe('Office manager')
        ->and($dana->user_id)->toBe(getDefaultAdmin()->id);
});

it('moves a deal to another stage and changes its value', function () {
    $org = ajLead();
    act('create_deal', ['title' => 'AJ Harbor implants', 'value' => '9000', 'expected_close_date' => '', 'person_id' => (string) $org->persons()->first()->id], $org)->assertOk();
    $deal = Lead::query()->where('title', 'AJ Harbor implants')->firstOrFail();
    $next = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $deal->lead_pipeline_id)->where('id', '!=', $deal->lead_pipeline_stage_id)->whereNotIn('code', ['won', 'lost'])->value('id');

    act('update_deal', ['deal_id' => (string) $deal->id, 'stage_id' => (string) $next, 'value' => '15000', 'expected_close_date' => now()->addMonth()->toDateString()], $org)->assertOk();

    $deal->refresh();
    expect($deal->lead_pipeline_stage_id)->toBe($next)->and((float) $deal->lead_value)->toBe(15000.0);
});

it('checks every confirmed value again', function () {
    $org = ajLead();
    act('add_note', ['note' => ''], $org)->assertStatus(422);
    act('create_lead', ['name' => $org->name])->assertStatus(422);
    act('update_contact', ['person_id' => '999999999', 'email' => 'x@example.test'], $org)->assertStatus(422);
    act('drop_tables', ['x' => 'y'], $org)->assertStatus(422);

    expect(fn () => app(AgentActions::class)->perform('add_note', ['organization_id' => $org->id, 'note' => 'x'], getDefaultAdmin(), [999999]))
        ->toThrow(HttpException::class);
});

it('answers questions about the data from the database', function () {
    $org = ajLead();
    $person = $org->persons()->first();
    act('create_deal', ['title' => 'AJ Quiet deal', 'value' => '99999999', 'expected_close_date' => now()->addDays(5)->toDateString(), 'person_id' => (string) $person->id], $org)->assertOk();
    DB::table('leads')->where('title', 'AJ Quiet deal')->update(['created_at' => now()->subDays(20), 'updated_at' => now()->subDays(20)]);

    $data = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'Which deals went quiet this week?'])->assertOk()->json();
    expect($data['type'])->toBe('brief')->and(collect($data['sections'][0]['items'] ?? [])->pluck('title')->implode('|'))->toContain('AJ Quiet deal');

    $closing = app(AgentInsights::class)->ask('closing_soon', 7, getDefaultAdmin(), null);
    expect(collect($closing['sections'][0]['items'])->pluck('title')->implode('|'))->toContain('AJ Quiet deal');

    expect(AgentInsights::days('this month'))->toBe(30)->and(AgentInsights::days('in the last 3 weeks'))->toBe(21)
        ->and(AgentInsights::guess('how many calls did I make today'))->toBe('calls');
});

it('summarizes a lead\'s history without the AI model', function () {
    $org = ajLead();
    act('add_note', ['note' => 'Met at the dental expo'], $org)->assertOk();

    $data = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'Summarize the history of '.$org->name])->assertOk()->json();
    expect($data['type'])->toBe('brief')->and($data['reply'])->toContain($org->name)
        ->and($data['sections'][0]['items'][0]['title'])->toContain('Met at the dental expo');
});

it('creates a pipeline from a confirmed Jarvis card, only for admins', function () {
    $card = app(AgentActions::class)->propose('create_pipeline', ['name' => 'Wholesale Deals', 'stages' => "1. New seller lead\n2. Appointment\nOffer made, Under contract\nWon", 'won' => 'Closed', 'user' => getDefaultAdmin()], null, '');
    $fields = collect($card['fields'])->mapWithKeys(fn ($f) => [$f['name'] => $f['value']])->all();
    expect($card['title'])->toBe('Create a pipeline')->and($fields['stages'])->toBe("New seller lead\nAppointment\nOffer made\nUnder contract")
        ->and(DB::table('lead_pipelines')->where('name', 'Wholesale Deals')->exists())->toBeFalse();

    $before = DB::table('lead_pipelines')->where('is_default', 1)->value('id');
    act('create_pipeline', ['make_default' => 'no'] + $fields)->assertOk();
    $id = DB::table('lead_pipelines')->where('name', 'Wholesale Deals')->value('id');
    expect(DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $id)->orderBy('sort_order')->pluck('name')->all())
        ->toBe(['New seller lead', 'Appointment', 'Offer made', 'Under contract', 'Closed', 'Lost'])
        ->and(DB::table('lead_pipelines')->where('is_default', 1)->value('id'))->toBe($before);
    act('create_pipeline', ['make_default' => 'no'] + $fields)->assertStatus(422);
    DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $id)->delete();
    DB::table('lead_pipelines')->where('id', $id)->delete();
});

it('greets a brand-new account as its setup guide', function () {
    test()->actingAs(getDefaultAdmin(), 'user');
    $brain = app(AgentBrain::class);
    expect((fn () => $this->setupGuide(true))->call($brain))->toContain('brand new')->toContain('create_pipeline')->toContain('import_csv')
        ->and((fn () => $this->setupGuide(false))->call($brain))->not->toContain('brand new')->toContain('Pipelines in this account');
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.tasks.index'))->assertOk()->assertSee('"newAccount":'.(AgentBrain::newAccount() ? 'true' : 'false'), false);
});
