<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Workspace\Ai\Agent;
use Webkul\Workspace\Ai\AgentActions;
use Webkul\Workspace\Ai\AgentBrain;

uses(DatabaseTransactions::class);

beforeEach(function () {
    Http::preventStrayRequests();
    test()->withoutMiddleware(ThrottleRequests::class);
    config(['workspace.ai.key' => 'test-key', 'workspace.ai.url' => 'https://api.mistral.ai/v1', 'workspace.ai.agent_web' => true]);
});

/** A model turn that calls tools. */
function toolTurn(array $calls): array
{
    return ['choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => array_map(fn ($c, $i) => [
        'id' => 'call'.str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'type' => 'function', 'function' => ['name' => $c[0], 'arguments' => json_encode($c[1])],
    ], $calls, array_keys($calls))]]], 'usage' => ['total_tokens' => 1000]];
}

function textTurn(string $text): array
{
    return ['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => $text]]], 'usage' => ['total_tokens' => 500]];
}

function brainLead(string $name = 'ZB Brain Test Co'): Organization
{
    $org = Organization::query()->create(['name' => $name.' '.uniqid(), 'user_id' => getDefaultAdmin()->id]);

    return $org;
}

it('plans with tools, proposes changes as cards and saves nothing', function () {
    $lead = brainLead();
    $before = Activity::query()->count();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(toolTurn([['search_crm', ['query' => $lead->name]]]))
        ->push(toolTurn([['propose_change', ['action' => 'schedule_follow_up', 'lead_id' => $lead->id, 'values' => ['kind' => 'task', 'title' => 'Send pricing', 'date' => now()->addDays(3)->toDateString(), 'time' => '09:30']]],
            ['propose_change', ['action' => 'add_note', 'lead_id' => $lead->id, 'values' => ['note' => 'Wants pricing for 5 agents']]]]))
        ->push(textTurn('Two cards are ready for you to confirm.')),
    ]);

    $response = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), [
        'message' => 'add a note and a task for '.$lead->name, 'history' => [['role' => 'user', 'content' => 'hi'], ['role' => 'assistant', 'content' => 'Hello']], 'page' => ['path' => '/admin/dashboard'],
    ])->assertOk()->assertJsonPath('type', 'agent');

    expect($response->json('cards'))->toHaveCount(2)
        ->and($response->json('cards.0.proposal.action'))->toBe('schedule_follow_up')
        ->and(collect($response->json('cards.0.proposal.fields'))->pluck('value', 'name')->all())->toMatchArray(['title' => 'Send pricing', 'time' => '09:30'])
        ->and($response->json('steps'))->toContain('Searched the CRM')
        ->and(Activity::query()->count())->toBe($before);

    // The model was told the card is not saved, and saw the earlier turns.
    $second = Http::recorded()[1][0]->data();
    expect(collect($second['messages'])->pluck('role')->all())->toContain('tool')
        ->and(collect(Http::recorded()[2][0]->data()['messages'])->where('role', 'tool')->last()['content'])->toContain('"saved":false')
        ->and(collect(Http::recorded()[0][0]->data()['messages'])->pluck('content')->all())->toContain('Hello')
        ->and(Http::recorded()[0][0]->data()['model'])->toBe(config('workspace.ai.agent_model'));
});

it('knows the record on screen', function () {
    $lead = brainLead();
    Http::fake(['api.mistral.ai/*' => Http::response(textTurn('Looking at it.'))]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'summarize this', 'page' => ['path' => '/admin/workspace/leads/'.$lead->id]])->assertOk();

    expect(Http::recorded()[0][0]->data()['messages'][0]['content'])->toContain('lead_id '.$lead->id)->toContain($lead->name);
});

it('keeps tools inside the person\'s data scope', function () {
    $lead = brainLead();
    Http::fake(['api.mistral.ai/*' => Http::sequence()->push(toolTurn([['get_lead', ['lead_id' => $lead->id]], ['propose_change', ['action' => 'add_note', 'lead_id' => $lead->id, 'values' => ['note' => 'x']]]]))->push(textTurn('Done.'))]);

    $run = app(AgentBrain::class)->run('read it', [], [], getDefaultAdmin(), [999999]);

    $tools = collect(Http::recorded()[1][0]->data()['messages'])->where('role', 'tool')->pluck('content');
    expect($tools->every(fn ($c) => str_contains($c, 'No lead with that id')))->toBeTrue()->and($run['cards'])->toBe([]);
});

it('reads only public web pages', function () {
    $brain = app(AgentBrain::class);
    $public = (new ReflectionMethod($brain, 'publicHost'));
    foreach (['127.0.0.1', '10.1.2.3', '169.254.169.254', '192.168.0.4', 'localhost', 'mysql.railway.internal', '::1'] as $host) {
        expect($public->invoke($brain, $host))->toBeFalse();
    }
    expect($public->invoke($brain, '93.184.216.34'))->toBeTrue();

    $read = new ReflectionMethod($brain, 'readWebpage');
    expect($read->invoke($brain, 'http://127.0.0.1/admin'))->toHaveKey('error')
        ->and($read->invoke($brain, 'https://user:pw@example.com/'))->toHaveKey('error')
        ->and($read->invoke($brain, 'https://93.184.216.34:8080/'))->toHaveKey('error');
});

it('remembers and forgets preferences per person', function () {
    $admin = getDefaultAdmin();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(toolTurn([['remember', ['note' => 'Schedule follow-ups at 9:30am']]]))->push(textTurn('Saved.'))
        ->push(textTurn('Noted.'))
        ->push(toolTurn([['forget', ['contains' => 'follow-ups']]]))->push(textTurn('Forgotten.')),
    ]);
    $brain = fn () => app(AgentBrain::class);

    $brain()->run('always schedule follow-ups at 9:30am', [], [], $admin, null);
    expect(DB::table('workspace_agent_memories')->where('user_id', $admin->id)->pluck('note')->all())->toContain('Schedule follow-ups at 9:30am');

    $brain()->run('schedule a call', [], [], $admin, null);
    expect(Http::recorded()[2][0]->data()['messages'][0]['content'])->toContain('Schedule follow-ups at 9:30am');

    $brain()->run('forget the follow-up time', [], [], $admin, null);
    expect(DB::table('workspace_agent_memories')->where('user_id', $admin->id)->where('note', 'like', '%follow-ups%')->exists())->toBeFalse();
});

it('falls back to the simple assistant when the model fails', function () {
    Http::fake(['api.mistral.ai/*' => Http::response(['message' => 'down'], 500)]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'which deals went quiet this week?'])
        ->assertOk()->assertJsonPath('type', 'brief');
});

it('stops after its step limit and still answers', function () {
    config(['workspace.ai.agent_steps' => 2]);
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(toolTurn([['find_deals', ['sort' => 'hottest']]]))->push(toolTurn([['list_tasks', ['scope' => 'overdue']]]))->push(textTurn('Here is what I found.')),
    ]);

    $run = app(AgentBrain::class)->run('go', [], [], getDefaultAdmin(), null);

    expect($run['reply'])->toBe('Here is what I found.')->and(Http::recorded())->toHaveCount(3)
        ->and(Http::recorded()[2][0]->data()['tool_choice'])->toBe('none');
});

it('reschedules or completes a task only after Confirm', function () {
    $admin = getDefaultAdmin();
    $task = Activity::query()->create(['type' => 'call', 'title' => 'ZB call back', 'is_done' => 0, 'user_id' => $admin->id, 'schedule_from' => now()->subDay(), 'schedule_to' => now()->subDay()->addMinutes(30)]);
    $proposal = app(AgentActions::class)->propose('update_task', ['task_id' => $task->id, 'date' => now()->addDay()->toDateString(), 'user' => $admin], null, '');
    expect(collect($proposal['fields'])->pluck('value', 'name')['task_id'])->toBe((string) $task->id)
        ->and($task->fresh()->schedule_from->isPast())->toBeTrue();

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.agent.act'), ['action' => 'update_task', 'fields' => ['task_id' => (string) $task->id, 'date' => now()->addDay()->toDateString(), 'time' => '09:30', 'done' => 'no']])->assertOk();
    expect($task->fresh()->schedule_from->format('H:i'))->toBe('09:30')->and($task->fresh()->schedule_from->isFuture())->toBeTrue()
        ->and($task->fresh()->schedule_to->diffInMinutes($task->fresh()->schedule_from, true))->toEqual(30);

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.agent.act'), ['action' => 'update_task', 'fields' => ['task_id' => (string) $task->id, 'done' => 'yes']])->assertOk();
    expect((int) $task->fresh()->is_done)->toBe(1);
});

it('offers one-tap follow-ups in the briefing only with the model', function () {
    Http::fake(['api.mistral.ai/*' => Http::response(textTurn('Start with the quiet deals.'))]);
    $agent = app(Agent::class);
    $section = (new ReflectionMethod($agent, 'oneTap'))->invoke($agent, ['key' => 'stale', 'title' => 'Deals gone quiet', 'items' => [['title' => 'Big deal · Acme', 'detail' => '', 'url' => null]]]);

    expect($section['actions'][0]['label'])->toBe('Revive the top 3')->and($section['items'][0]['prompt'])->toContain('Big deal · Acme');
});
