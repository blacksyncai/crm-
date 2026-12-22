<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Ai\Agent;
use Webkul\Workspace\Ai\Mistral;

function agentWithoutAi(): void
{
    app()->instance(Mistral::class, new class extends Mistral
    {
        public function configured(): bool
        {
            return false;
        }
    });
}

beforeEach(function () {
    Http::preventStrayRequests();
});

afterEach(function () {
    $ids = Activity::query()->where('title', 'like', 'AG %')->pluck('id');
    DB::table('workspace_organization_activities')->whereIn('activity_id', $ids)->delete();
    Activity::query()->whereIn('id', $ids)->delete();
    Person::query()->where('name', 'like', 'AG Person %')->delete();
    Organization::query()->where('name', 'like', 'AG Client %')->delete();
});

it('mounts the agent dock on workspace pages', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.tasks.index'))
        ->assertOk()->assertSee('id="ws-agent"', false)->assertSee('ws-agent-config', false);
});

it('briefs on overdue work and gone-quiet clients without the AI model', function () {
    agentWithoutAi();
    $admin = getDefaultAdmin();
    $task = Activity::create(['type' => 'call', 'title' => 'AG Call back the owner', 'schedule_from' => now()->subDays(2), 'schedule_to' => now()->subDays(2)->addMinutes(30), 'is_done' => 0, 'user_id' => $admin->id]);

    $data = test()->actingAs($admin, 'user')->postJson(route('admin.workspace.agent.brief'))->assertOk()->json();

    expect($data['type'])->toBe('brief')
        ->and($data['reply'])->toBeString()->not->toBe('')
        ->and(collect($data['sections'])->pluck('key'))->toContain('overdue')
        ->and(collect(collect($data['sections'])->firstWhere('key', 'overdue')['items'])->pluck('title'))->toContain($task->title);
});

it('proposes a task with a due date and the named lead, and creates nothing', function () {
    agentWithoutAi();
    $admin = getDefaultAdmin();
    $client = Organization::create(['name' => 'AG Client Harbor '.uniqid(), 'user_id' => $admin->id]);
    $before = Activity::query()->count();

    $data = test()->actingAs($admin, 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'Remind me tomorrow to call '.$client->name.' about pricing'])->assertOk()->json();

    expect($data['type'])->toBe('task')
        ->and($data['task']['title'])->toBe('Call '.$client->name.' about pricing')
        ->and($data['task']['due'])->toBe(now()->addDay()->toDateString())
        ->and($data['task']['organization_id'])->toBe($client->id)
        ->and(Activity::query()->count())->toBe($before);
});

it('drafts an email for review without sending it', function () {
    $admin = getDefaultAdmin();
    $client = Organization::create(['name' => 'AG Client Dental '.uniqid(), 'user_id' => $admin->id]);
    Person::create(['name' => 'AG Person Dana', 'emails' => [['value' => 'dana@example.test', 'label' => 'work']], 'organization_id' => $client->id, 'user_id' => $admin->id]);
    config(['workspace.ai.key' => 'test-key']);
    Http::fake(['*' => Http::sequence()
        ->push(['choices' => [['message' => ['content' => json_encode(['intent' => 'draft_email', 'lead' => $client->name, 'instruction' => 'follow up on the quote'])]]]])
        ->push(['choices' => [['message' => ['content' => json_encode(['subject' => 'Your quote', 'body' => 'Hi Dana, following up on the quote.'])]]]]),
    ]);
    Mail::fake();

    $data = test()->actingAs($admin, 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'Draft a follow-up email to '.$client->name.' about the quote'])->assertOk()->json();

    expect($data['type'])->toBe('draft')
        ->and($data['draft']['to'])->toBe('dana@example.test')
        ->and($data['draft']['subject'])->toBe('Your quote')
        ->and($data['draft']['lead_url'])->toBe(route('admin.workspace.leads.view', $client->id));
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
});

it('asks who an email is for when no lead matches', function () {
    agentWithoutAi();

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'Draft an email'])
        ->assertOk()->assertJsonPath('type', 'answer')->assertJson(fn ($json) => $json->where('reply', fn ($reply) => str_contains($reply, 'Who is the email for'))->etc());
});

it('reads due dates and task titles in plain words', function () {
    expect(Agent::dueIn('call them tomorrow'))->toBe(now()->addDay()->toDateString())
        ->and(Agent::dueIn('in 3 days'))->toBe(now()->addDays(3)->toDateString())
        ->and(Agent::dueIn('no date here'))->toBeNull()
        ->and(Agent::taskTitle('Remind me on friday to send the proposal'))->toBe('Send the proposal')
        ->and(Agent::taskTitle('task: book the walkthrough next week'))->toBe('Book the walkthrough');
});
