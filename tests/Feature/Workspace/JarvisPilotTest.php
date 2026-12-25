<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Lead\Models\Lead;
use Webkul\Workspace\Ai\AgentBrain;
use Webkul\Workspace\Ai\PilotPolicy;
use Webkul\Workspace\Models\TaskPipeline;
use Webkul\Workspace\Services\TaskBoard;

uses(DatabaseTransactions::class);

function pilotPage(): array
{
    return ['path' => '/admin/workspace/leads', 'title' => 'Leads', 'text' => 'Leads 45', 'elements' => [
        ['id' => 1, 'tag' => 'a', 'label' => '6625 Buckingham, Allen Park, MI', 'href' => '/admin/workspace/leads/2'],
        ['id' => 2, 'tag' => 'button', 'label' => 'Send email', 'form' => '/admin/workspace/leads/2/email', 'method' => 'POST', 'submit' => true],
        ['id' => 3, 'tag' => 'input', 'type' => 'search', 'label' => 'Search leads'],
        ['id' => 4, 'tag' => 'input', 'type' => 'password', 'label' => 'Password'],
        ['id' => 5, 'tag' => 'a', 'label' => 'Call', 'href' => 'tel:+13135550100'],
        ['id' => 6, 'tag' => 'button', 'label' => 'Delete lead'],
        ['id' => 7, 'tag' => 'button', 'label' => 'Save notes', 'method' => 'POST', 'submit' => true],
    ]];
}

it('lets Jarvis open pages and type, but makes sending, calling, deleting and saving wait for an OK', function () {
    $e = pilotPage()['elements'];
    expect(PilotPolicy::check(['type' => 'click', 'target' => 1], $e)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'type', 'target' => 3, 'text' => 'Buckingham'], $e)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 2], $e))->toMatchArray(['gate' => 'confirm', 'why' => 'This could send a message.'])
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 5], $e)['gate'])->toBe('confirm')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 6], $e)['why'])->toBe('This could delete or change records.')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 7], $e))->toMatchArray(['gate' => 'confirm', 'why' => 'This saves a change.']);

    $views = [['id' => 1, 'tag' => 'button', 'label' => 'Needs reply 7'], ['id' => 2, 'tag' => 'button', 'label' => 'Reply'], ['id' => 3, 'tag' => 'button', 'label' => 'Sent'], ['id' => 4, 'tag' => 'button', 'label' => 'Send now']];
    expect(PilotPolicy::check(['type' => 'click', 'target' => 1], $views)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 2], $views)['gate'])->toBe('confirm')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 3], $views)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 4], $views)['gate'])->toBe('confirm');
});

it('refuses passwords, unknown controls, other sites, signing out and switching workspaces', function () {
    $e = pilotPage()['elements'];
    expect(PilotPolicy::check(['type' => 'type', 'target' => 4, 'text' => 'x'], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 99], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'navigate', 'url' => 'https://evil.example/admin'], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'navigate', 'url' => '/admin/logout'], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'navigate', 'url' => '/admin/workspace/owner/workspaces/1/open'], $e)['gate'])->toBe('blocked')
        ->and(PilotPolicy::check(['type' => 'navigate', 'url' => '/admin/workspace/leads?q=Mead'], $e)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'hack'], $e)['gate'])->toBe('blocked');
});

function pilotTurn(array $calls): array
{
    return ['choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => array_map(fn ($c, $i) => [
        'id' => 'pc'.$i, 'type' => 'function', 'function' => ['name' => $c[0], 'arguments' => json_encode($c[1])],
    ], $calls, array_keys($calls))]]], 'usage' => ['total_tokens' => 100]];
}

function pilotAi(): void
{
    config(['workspace.ai.key' => 'test-key', 'workspace.ai.url' => 'https://api.mistral.ai/v1']);
}

it('looks data up directly, then acts on screen, carrying what it found to the next step', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['find_deals', ['sort' => 'value', 'limit' => 3]], ['list_tasks', ['scope' => 'overdue']]]))
        ->push(pilotTurn([['screen_action', ['type' => 'click', 'target' => 1, 'say' => 'Opening the Buckingham lead']]]))]);

    $step = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Open my biggest deal', 'page' => pilotPage()])->assertOk()
        ->assertJson(['gate' => 'run', 'say' => 'Opening the Buckingham lead', 'action' => ['type' => 'click', 'target' => 1], 'step' => 1, 'limit' => 40])->json();

    expect($step['looked'])->toContain('Looked through deals', 'Checked tasks')
        ->and($step['notes'])->toHaveCount(2)->and($step['notes'][0])->toStartWith('find_deals');
    Http::assertSent(fn ($r) => collect($r['messages'] ?? [])->contains(fn ($m) => ($m['role'] ?? '') === 'tool' && ($m['name'] ?? '') === 'find_deals'));
});

it('looks before it answers, and opens what the goal asks to see before finishing', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['find_deals', ['limit' => 1]], ['finish', ['answer' => '']]]))
        ->push(pilotTurn([['finish', ['answer' => 'Your top deal is shown.']]]))
        ->push(pilotTurn([['screen_action', ['type' => 'navigate', 'url' => '/admin/workspace/leads/2', 'say' => 'Opening it']]]))]);

    $step = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Open my top deal', 'page' => pilotPage()])->assertOk()->json();

    expect($step['action'])->toMatchArray(['type' => 'navigate', 'url' => '/admin/workspace/leads/2'])->and($step['gate'])->toBe('run')
        ->and($step['notes'][0])->toStartWith('find_deals');
    Http::assertSentCount(3);
});

it('asks again once when the answer comes back empty', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['finish', ['answer' => 'Done.']]]))
        ->push(pilotTurn([['finish', ['answer' => '3 deals moved this week.']]]))]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Which deals moved stage this week?', 'page' => pilotPage()])->assertOk()
        ->assertJson(['action' => ['type' => 'done', 'text' => '3 deals moved this week.']]);
});

it('reads an answer whose arguments were cut off or carry raw line breaks', function () {
    pilotAi();
    $cut = ['choices' => [['finish_reason' => 'length', 'message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [
        ['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'finish', 'arguments' => "{\"answer\": \"Call 6625 Buckingham first:\nheir named, 96 days left, and it is free and"]],
    ]]]], 'usage' => ['total_tokens' => 100]];
    Http::fake(['api.mistral.ai/*' => Http::response($cut)]);

    $text = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Who first?', 'page' => pilotPage()])->assertOk()->json('action.text');

    expect($text)->toStartWith('Call 6625 Buckingham first:')->toContain('96 days left');
});

it('refuses a third identical action and answers instead', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['screen_action', ['type' => 'click', 'target' => 1, 'say' => 'Clicking again']]]))
        ->push(pilotTurn([['screen_action', ['type' => 'click', 'target' => 1, 'say' => 'Clicking again']]]))
        ->push(pilotTurn([['finish', ['answer' => 'The newest email is from Dana about pricing.']]]))]);
    $done = array_fill(0, 2, ['action' => ['type' => 'click', 'target' => 1, 'text' => '', 'url' => ''], 'result' => 'clicked']);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Who emailed me?', 'page' => pilotPage(), 'done' => $done])->assertOk()
        ->assertJson(['action' => ['type' => 'done', 'text' => 'The newest email is from Dana about pricing.']]);
});

it('never lets the screen layer use a tool that changes data', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['propose_change', ['action' => 'add_note', 'lead_id' => 1, 'values' => ['note' => 'x']]]]))
        ->push(pilotTurn([['finish', ['answer' => 'Nothing to change.']]]))]);

    $step = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Add a note', 'page' => pilotPage()])->assertOk()->json();

    expect($step['notes'][0])->toContain('Not allowed here')->and($step['action'])->toMatchArray(['type' => 'done', 'text' => 'Nothing to change.']);
});

it('makes a send wait for the OK and carries a finished answer', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['screen_action', ['type' => 'click', 'target' => 2, 'say' => 'Sending the email']]]))
        ->push(pilotTurn([['finish', ['answer' => 'It is worth $135,284 by the county estimate.']]]))]);
    $as = test()->actingAs(getDefaultAdmin(), 'user');

    $as->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Email them', 'page' => pilotPage(), 'count' => 3])->assertOk()
        ->assertJson(['gate' => 'confirm', 'target' => ['id' => 2, 'label' => 'Send email'], 'step' => 4]);
    $as->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'What is it worth?', 'page' => pilotPage()])->assertOk()
        ->assertJson(['gate' => 'run', 'action' => ['type' => 'done', 'text' => 'It is worth $135,284 by the county estimate.']]);
});

it('pauses at the step limit until the person lets him keep going', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['finish', ['answer' => 'Done after more steps.']]]))]);
    $as = test()->actingAs(getDefaultAdmin(), 'user');

    $as->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Long job', 'page' => pilotPage(), 'count' => 40])->assertOk()
        ->assertJson(['action' => ['type' => 'ask'], 'step' => 41, 'limit' => 40, 'cap' => true]);
    Http::assertNothingSent();

    $as->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Long job', 'page' => pilotPage(), 'count' => 40, 'stretches' => 1])->assertOk()
        ->assertJson(['action' => ['type' => 'done'], 'step' => 41, 'limit' => 80]);
});

it('tells which deals moved stage and what is overdue on a task board', function () {
    $admin = getDefaultAdmin();
    $pipeline = DB::table('lead_pipelines')->where('is_default', 1)->first() ?? DB::table('lead_pipelines')->first();
    $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline->id)->orderBy('sort_order')->get();
    $deal = Lead::create(['title' => 'JP Stage mover '.uniqid(), 'user_id' => $admin->id, 'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stages[1]->id,
        'lead_value' => 500, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'status' => 1]);
    $act = DB::table('activities')->insertGetId(['type' => 'system', 'title' => 'Updated Stage', 'is_done' => 1, 'user_id' => $admin->id, 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2),
        'additional' => json_encode(['attribute' => 'Stage', 'new' => ['value' => $stages[1]->id, 'label' => $stages[1]->name], 'old' => ['value' => $stages[0]->id, 'label' => $stages[0]->name]])]);
    DB::table('lead_activities')->insert(['lead_id' => $deal->id, 'activity_id' => $act]);
    $other = Lead::create(['title' => 'JP History mover '.uniqid(), 'user_id' => $admin->id, 'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stages[2]->id,
        'lead_value' => 900, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'status' => 1]);
    DB::table('workspace_stage_history')->insert(['lead_id' => $other->id, 'previous_stage_id' => $stages[1]->id, 'new_stage_id' => $stages[2]->id, 'user_id' => $admin->id, 'actor' => 'user', 'reason' => 'Demo held', 'entered_at' => now()->subDay(), 'seconds_in_previous_stage' => 172800]);

    $board = TaskPipeline::query()->firstOrCreate(['name' => 'Admin work'], ['stages' => '[]']);
    $task = DB::table('activities')->insertGetId(['type' => TaskBoard::TYPE, 'title' => 'JP Renew the license '.uniqid(), 'is_done' => 0, 'user_id' => $admin->id,
        'schedule_from' => now()->subDays(3), 'schedule_to' => now()->subDays(3), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('workspace_task_states')->insert(['activity_id' => $task, 'pipeline_id' => $board->id, 'status' => 'todo', 'priority' => 'high', 'created_at' => now(), 'updated_at' => now()]);

    $brain = app(AgentBrain::class);
    $moved = $brain->lookup('stage_changes', ['days' => 7, 'limit' => 40], $admin, null);
    $overdue = $brain->lookup('list_tasks', ['scope' => 'overdue', 'board' => 'Admin work'], $admin, null);
    $boards = $brain->lookup('task_boards', [], $admin, null);

    expect(collect($moved['changes'])->firstWhere('deal_id', $deal->id))->toMatchArray(['from' => $stages[0]->name, 'to' => $stages[1]->name])
        ->and(collect($moved['changes'])->firstWhere('deal_id', $other->id))->toMatchArray(['from' => $stages[1]->name, 'to' => $stages[2]->name, 'why' => 'Demo held', 'days_in_previous_stage' => 2.0])
        ->and(collect($overdue['tasks'])->firstWhere('task_id', $task))->toMatchArray(['board' => 'Admin work', 'priority' => 'high'])
        ->and(collect($boards['boards'])->firstWhere('board', 'Admin work')['overdue'])->toBeGreaterThanOrEqual(1)
        ->and($brain->lookup('propose_change', [], $admin, null))->toHaveKey('error');
});

it('shows Jarvis on screen in the CRM layout', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.leads.index'))->assertOk()->assertSee('pilotUrl', false);
});
