<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\User;
use Webkul\Workspace\Ai\AgentBrain;
use Webkul\Workspace\Ai\PilotPolicy;
use Webkul\Workspace\Ai\PilotWrites;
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

it('never lets the screen layer use the chat\'s other tools that change things', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['draft_email', ['lead_id' => 1, 'instruction' => 'x']]]))
        ->push(pilotTurn([['finish', ['headline' => 'Nothing to change.', 'answer' => 'Nothing to change.']]]))]);

    $step = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Email them', 'page' => pilotPage()])->assertOk()->json();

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

function pilotDeal(): array
{
    $admin = getDefaultAdmin();
    $pipeline = DB::table('lead_pipelines')->where('is_default', 1)->first() ?? DB::table('lead_pipelines')->first();
    $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline->id)->orderBy('sort_order')->get();
    $deal = Lead::create(['title' => 'JP Move me '.uniqid(), 'user_id' => $admin->id, 'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stages[0]->id,
        'lead_value' => 700, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'status' => 1]);

    return [$deal, $stages];
}

it('runs on the fast model and says a short headline out loud', function () {
    pilotAi();
    config(['workspace.ai.pilot_model' => 'fast-model']);
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['task_boards', []]]))
        ->push(pilotTurn([['finish', ['headline' => 'Admin work has the most overdue tasks.', 'answer' => "Admin work: 7 overdue.\nClient work: 3 overdue."]]]))]);

    $step = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Which board has the most overdue?', 'page' => pilotPage()])->assertOk()->json();

    expect($step['speak'])->toBe('Admin work has the most overdue tasks.')->and($step['action']['text'])->toContain('Client work: 3')
        ->and($step['turns_ms'])->toHaveCount(2)->and($step['ms'])->toBeInt();
    Http::assertSent(fn ($r) => ($r['model'] ?? null) === 'fast-model');
});

it('streams each lookup as progress, then the step', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['task_boards', []]]))
        ->push(pilotTurn([['finish', ['headline' => 'Done.', 'answer' => 'Boards checked.']]]))]);

    $body = test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.agent.pilot.stream'), ['goal' => 'Check boards', 'page' => pilotPage()])->assertOk()->streamedContent();
    $events = collect(explode("\n\n", $body))->filter(fn ($l) => str_starts_with(trim($l), 'data:'))->map(fn ($l) => json_decode(substr(trim($l), 5), true))->values();

    expect($events->pluck('t')->all())->toBe(['start', 'think', 'look', 'think', 'step'])
        ->and($events[2]['text'])->toBe('Looked at the task boards')
        ->and($events[4]['action'])->toMatchArray(['type' => 'done', 'text' => 'Boards checked.']);
});

it('shows exactly what a stage move changes, makes it only on Allow, and can undo it', function () {
    pilotAi();
    [$deal, $stages] = pilotDeal();
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['propose_change', ['kind' => 'move_deal', 'deal_id' => $deal->id, 'stage' => $stages[1]->name]]]))]);
    $as = test()->actingAs(getDefaultAdmin(), 'user');

    $step = $as->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Move it on', 'page' => pilotPage()])->assertOk()
        ->assertJson(['gate' => 'confirm', 'action' => ['type' => 'change'], 'change' => ['kind' => 'move_deal', 'title' => 'Move "'.$deal->title.'" to '.$stages[1]->name]])->json();
    expect($step['change']['lines'][1])->toBe(['label' => 'Stage', 'from' => $stages[0]->name, 'to' => $stages[1]->name])
        ->and((int) DB::table('leads')->where('id', $deal->id)->value('lead_pipeline_stage_id'))->toBe($stages[0]->id);

    $made = $as->postJson(route('admin.workspace.agent.pilot.apply'), ['token' => $step['change']['token']])->assertOk()->assertJson(['ok' => true])->json();
    expect((int) DB::table('leads')->where('id', $deal->id)->value('lead_pipeline_stage_id'))->toBe($stages[1]->id)->and($made['audit_id'])->toBeInt();
    $as->postJson(route('admin.workspace.agent.pilot.apply'), ['token' => $step['change']['token']])->assertStatus(410);

    $as->postJson(route('admin.workspace.agent.pilot.undo'), ['audit_id' => $made['audit_id']])->assertOk()->assertJson(['ok' => true]);
    expect((int) DB::table('leads')->where('id', $deal->id)->value('lead_pipeline_stage_id'))->toBe($stages[0]->id);
});

it('adds a note, creates and completes a task on a board, and sets a follow-up, each behind Allow and undoable', function () {
    $admin = getDefaultAdmin();
    test()->actingAs($admin, 'user');
    $writes = app(PilotWrites::class);
    $lead = DB::table('organizations')->insertGetId(['name' => 'JP Note Co '.uniqid(), 'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
    $board = TaskPipeline::query()->firstOrCreate(['name' => 'Admin work'], ['stages' => '[]']);

    $note = $writes->preview(['kind' => 'add_note', 'lead_id' => $lead, 'text' => 'Called the heir, call back Friday.'], $admin, null);
    expect($note['lines'][1])->toBe(['label' => 'Note', 'to' => 'Called the heir, call back Friday.'])
        ->and(DB::table('activities')->where('comment', 'Called the heir, call back Friday.')->exists())->toBeFalse();
    $made = $writes->apply($note['token'], $admin);
    expect(DB::table('activities')->where('comment', 'Called the heir, call back Friday.')->exists())->toBeTrue();
    $writes->undo($made['audit_id'], $admin);
    expect(DB::table('activities')->where('comment', 'Called the heir, call back Friday.')->exists())->toBeFalse();

    $task = $writes->preview(['kind' => 'create_task', 'text' => 'JP File the deed '.uniqid(), 'board' => 'admin', 'due' => now()->addDay()->toDateString(), 'lead_id' => $lead], $admin, null);
    expect(collect($task['lines'])->firstWhere('label', 'Board')['to'])->toBe('Admin work');
    $writes->apply($task['token'], $admin);
    $taskId = (int) DB::table('activities')->where('title', $task['lines'][0]['to'])->value('id');
    expect((int) DB::table('workspace_task_states')->where('activity_id', $taskId)->value('pipeline_id'))->toBe($board->id);

    $done = $writes->preview(['kind' => 'complete_task', 'task_id' => $taskId], $admin, null);
    expect($done['lines'][2])->toMatchArray(['label' => 'Status', 'to' => 'Done']);
    $closed = $writes->apply($done['token'], $admin);
    expect((int) DB::table('activities')->where('id', $taskId)->value('is_done'))->toBe(1);
    $writes->undo($closed['audit_id'], $admin);
    expect((int) DB::table('activities')->where('id', $taskId)->value('is_done'))->toBe(0);

    $follow = $writes->preview(['kind' => 'follow_up', 'lead_id' => $lead, 'due' => now()->addDays(3)->toDateString()], $admin, null);
    expect(collect($follow['lines'])->firstWhere('label', 'Next follow-up'))->toMatchArray(['from' => 'none']);
    $writes->apply($follow['token'], $admin);
    expect(DB::table('workspace_lead_profiles')->where('organization_id', $lead)->value('next_follow_up_at'))->not->toBeNull();

    expect($writes->preview(['kind' => 'move_deal', 'deal_id' => 999999999, 'stage' => 'x'], $admin, null))->toMatchArray(['ok' => false])
        ->and($writes->preview(['kind' => 'send_email'], $admin, null)['ok'])->toBeFalse()
        ->and($writes->preview(['kind' => 'add_note', 'lead_id' => $lead, 'text' => 'x'], $admin, [-1])['error'])->toContain('not one this user can change');
});

it('will not make a change for someone else', function () {
    $admin = getDefaultAdmin();
    test()->actingAs($admin, 'user');
    [$deal, $stages] = pilotDeal();
    $change = app(PilotWrites::class)->preview(['kind' => 'move_deal', 'deal_id' => $deal->id, 'stage' => $stages[1]->name], $admin, null);
    $other = User::query()->where('id', '!=', $admin->id)->first() ?? $admin->replicate()->fill(['email' => 'jp-'.uniqid().'@example.com']);
    $other->exists || $other->save();

    test()->actingAs($other, 'user')->postJson(route('admin.workspace.agent.pilot.apply'), ['token' => $change['token']])->assertStatus(410);
    expect((int) DB::table('leads')->where('id', $deal->id)->value('lead_pipeline_stage_id'))->toBe($stages[0]->id);
});

it('briefs the day: overdue by board, quiet deals and more, ranked with links', function () {
    $admin = getDefaultAdmin();
    $board = TaskPipeline::query()->firstOrCreate(['name' => 'Client work'], ['stages' => '[]']);
    $task = DB::table('activities')->insertGetId(['type' => TaskBoard::TYPE, 'title' => 'JP Overdue brief '.uniqid(), 'is_done' => 0, 'user_id' => $admin->id,
        'schedule_from' => now()->subDays(5), 'schedule_to' => now()->subDays(5), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('workspace_task_states')->insert(['activity_id' => $task, 'pipeline_id' => $board->id, 'status' => 'todo', 'priority' => 'normal', 'created_at' => now(), 'updated_at' => now()]);

    $plan = app(AgentBrain::class)->lookup('daily_plan', [], $admin, null);

    expect($plan['plan'])->not->toBeEmpty()->and($plan['plan'][0]['rank'])->toBe(1)
        ->and(collect($plan['plan'])->first(fn ($i) => $i['kind'] === 'overdue tasks' && str_contains($i['what'], 'Client work')))->not->toBeNull()
        ->and($plan['counts']['overdue_tasks'])->toBeGreaterThanOrEqual(1)
        ->and(collect($plan['plan'])->every(fn ($i) => ! empty($i['url'])))->toBeTrue();
});

it('puts the stream, Allow and Undo endpoints in the layout', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.leads.index'))->assertOk()
        ->assertSee('pilotStreamUrl', false)->assertSee('pilotApplyUrl', false)->assertSee('pilotUndoUrl', false);
});

it('stops going in circles on screen and answers', function () {
    pilotAi();
    $a = ['action' => ['type' => 'navigate', 'url' => '/admin/workspace?view=needs_reply'], 'result' => 'opened'];
    $b = ['action' => ['type' => 'click', 'target' => 22], 'result' => 'clicked, page changed'];
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['finish', ['headline' => '3 emails need a reply.', 'answer' => '3 emails need a reply.']]]))]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Show emails that need a reply', 'page' => pilotPage(), 'done' => [$a, $b, $a, $b, $a, $b]])
        ->assertOk()->assertJson(['action' => ['type' => 'done']]);
    Http::assertSent(fn ($r) => ! collect($r['tools'] ?? [])->contains(fn ($t) => $t['function']['name'] === 'screen_action')
        && str_contains(json_encode($r['messages']), 'going in circles'));
});

it('will not reopen the page it is already on', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['screen_action', ['type' => 'navigate', 'url' => '/admin/workspace/leads?stage=1', 'say' => 'Opening leads']]]))
        ->push(pilotTurn([['finish', ['headline' => 'Here are your leads.', 'answer' => 'Here are your leads.']]]))]);
    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Show my leads', 'page' => pilotPage()])
        ->assertOk()->assertJson(['action' => ['type' => 'done', 'text' => 'Here are your leads.']]);
});

it('does not go back round pages it already opened for the goal', function () {
    pilotAi();
    $opened = fn ($id) => ['action' => ['type' => 'navigate', 'url' => '/admin/workspace/leads/'.$id], 'result' => 'opened'];
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(pilotTurn([['screen_action', ['type' => 'navigate', 'url' => '/admin/workspace/leads/1', 'say' => 'Opening lead 1']]]))
        ->push(pilotTurn([['finish', ['headline' => 'All five are open.', 'answer' => 'All five are open.']]]))]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Open each of the top 5', 'page' => pilotPage(), 'done' => array_map($opened, [1, 2, 3, 4, 5])])
        ->assertOk()->assertJson(['action' => ['type' => 'done', 'text' => 'All five are open.']]);
});

it('finds leads by tag', function () {
    $admin = getDefaultAdmin();
    $lead = DB::table('organizations')->insertGetId(['name' => 'JP Tagged '.uniqid(), 'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('workspace_lead_labels')->insert(['organization_id' => $lead, 'label' => 'jp-forfeit-2027']);

    $found = app(AgentBrain::class)->lookup('search_crm', ['query' => 'jp-forfeit-2027'], $admin, null);

    expect($found['tags'][0])->toMatchArray(['tag' => 'jp-forfeit-2027', 'leads' => 1])->and($found['tags'][0]['url'])->toContain('tag=jp-forfeit-2027');
});

it('makes buttons that keep a change wait for the OK even outside a form', function () {
    $e = [['id' => 1, 'tag' => 'button', 'label' => 'Save task'], ['id' => 2, 'tag' => 'button', 'label' => 'Done'], ['id' => 3, 'tag' => 'button', 'label' => 'New task'],
        ['id' => 4, 'tag' => 'select', 'label' => 'Stage', 'options' => ['New', 'Won']], ['id' => 5, 'tag' => 'select', 'label' => 'Sort', 'form' => '/admin/workspace/leads', 'method' => 'GET'],
        ['id' => 6, 'tag' => 'button', 'label' => 'Create', 'form' => '/x', 'method' => 'PUT', 'submit' => true], ['id' => 7, 'tag' => 'a', 'label' => 'Add lead', 'href' => '/admin/workspace/leads/create']];
    expect(PilotPolicy::check(['type' => 'click', 'target' => 1], $e))->toMatchArray(['gate' => 'confirm', 'why' => 'This saves a change.'])
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 2], $e)['gate'])->toBe('confirm')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 3], $e)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'select', 'target' => 4, 'text' => 'Won'], $e)['gate'])->toBe('confirm')
        ->and(PilotPolicy::check(['type' => 'select', 'target' => 5, 'text' => 'Newest'], $e)['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 6], $e)['gate'])->toBe('confirm')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 7], $e)['gate'])->toBe('run');
});

it('takes no for an answer: after a declined change he neither proposes again nor acts on screen', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['finish', ['headline' => 'Left it as it was.', 'answer' => 'OK, I left it as it was.']]]))]);
    $no = ['action' => ['type' => 'change', 'target' => null, 'text' => 'Move deal', 'url' => ''], 'result' => 'the user said no; do not try this again'];

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Move my biggest deal on', 'page' => pilotPage(), 'done' => [$no]])
        ->assertOk()->assertJson(['action' => ['type' => 'done', 'text' => 'OK, I left it as it was.']]);
    Http::assertSent(fn ($r) => ! collect($r['tools'] ?? [])->contains(fn ($t) => in_array($t['function']['name'], ['propose_change', 'screen_action'], true)));
});

it('steers a change goal to propose_change instead of the form on screen', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['propose_change', ['kind' => 'create_task', 'text' => 'JP Check the deed', 'board' => 'General']]]))]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Create a task called check the deed', 'page' => pilotPage()])
        ->assertOk()->assertJson(['gate' => 'confirm', 'change' => ['kind' => 'create_task']]);
    Http::assertSent(fn ($r) => str_contains(json_encode($r['messages']), 'Do not open forms'));
});

it('opens several records in one finish, dropping any page that acts when opened', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['finish', ['headline' => 'Opened the 3 best.', 'answer' => 'The 3 best leads are open.',
        'open' => ['/admin/workspace/leads/1', '/admin/workspace/leads/2', '/admin/logout', 'https://evil.example/x', '/admin/workspace/leads/2', '/admin/workspace/leads/3']]]]))]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Find the 3 best leads and open each one', 'page' => pilotPage()])
        ->assertOk()->assertJson(['action' => ['type' => 'done'], 'open' => ['/admin/workspace/leads/1', '/admin/workspace/leads/2', '/admin/workspace/leads/3']]);
});

it('never lets Jarvis open pages that act when opened', function () {
    foreach (['/admin/logout', '/admin/workspace/notifications/4/read', '/admin/settings/data-transfer/imports/start/2', '/admin/workspace/mailboxes/google/callback', '/admin/workspace/leads/export.csv', '/admin/workspace/onboarding/enter'] as $url) {
        expect(PilotPolicy::check(['type' => 'navigate', 'url' => $url], [])['gate'])->toBe('blocked');
    }
    expect(PilotPolicy::check(['type' => 'navigate', 'url' => '/admin/workspace/leads?tag=x'], [])['gate'])->toBe('run')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 1], [['id' => 1, 'tag' => 'input', 'type' => 'checkbox', 'label' => 'Done', 'form' => '', 'method' => '']])['gate'])->toBe('confirm')
        ->and(PilotPolicy::check(['type' => 'click', 'target' => 1], [['id' => 1, 'tag' => 'div', 'role' => 'switch', 'label' => 'Notifications', 'form' => '', 'method' => '']])['gate'])->toBe('confirm')
        ->and(PilotPolicy::check(['type' => 'type', 'target' => 1, 'text' => 'x'], [['id' => 1, 'tag' => 'div', 'label' => 'Deal title', 'form' => '', 'method' => '']])['gate'])->toBe('confirm');
});

it('lists how to use Jarvis in the shortcuts help', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.tasks.index'))->assertOk()->assertSee('How to use Jarvis');
});

it('confirms an allowed change and stops, with no lookups or new proposals offered', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['finish', ['headline' => 'Note added to Acme.', 'answer' => 'I added the note to Acme. Undo is there if you want it back.']]]))]);
    $made = ['action' => ['type' => 'change', 'target' => null, 'text' => 'Add a note to Acme', 'url' => ''], 'result' => 'applied: Done: Add a note to Acme. (allowed by the user)'];

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Add a note to Acme saying hi', 'page' => pilotPage(), 'done' => [$made]])
        ->assertOk()->assertJson(['action' => ['type' => 'done'], 'speak' => 'Note added to Acme.']);
    Http::assertSent(fn ($r) => collect($r['tools'] ?? [])->pluck('function.name')->sort()->values()->all() === ['ask_user', 'finish'] && str_contains(json_encode($r['messages']), 'The change was just made'));
});

it('finds a task by its title and refuses to complete a different task than the one named', function () {
    $admin = getDefaultAdmin();
    test()->actingAs($admin, 'user');
    $writes = app(PilotWrites::class);
    $title = 'JP Zebra quarterly filing '.uniqid();
    $writes->apply($writes->preview(['kind' => 'create_task', 'text' => $title, 'board' => 'general'], $admin, null)['token'], $admin);
    $writes->apply($writes->preview(['kind' => 'create_task', 'text' => 'JP Other chore '.uniqid(), 'board' => 'general'], $admin, null)['token'], $admin);
    $id = (int) DB::table('activities')->where('title', $title)->value('id');
    $other = (int) DB::table('activities')->where('title', 'like', 'JP Other chore%')->value('id');

    $found = app(AgentBrain::class)->lookup('list_tasks', ['title' => 'zebra quarterly'], $admin, null);
    expect(collect($found['tasks'])->pluck('task_id')->all())->toBe([$id]);

    $wrong = $writes->preview(['kind' => 'complete_task', 'task_id' => $other, 'text' => 'Zebra quarterly filing'], $admin, null);
    expect($wrong['ok'])->toBeFalse()->and($wrong['error'])->toContain('is called');
    expect($writes->preview(['kind' => 'complete_task', 'task_id' => $id, 'text' => 'zebra quarterly filing'], $admin, null)['ok'])->toBeTrue();
});

it('steers an open-each goal to one finish with the record list', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['finish', ['headline' => 'Opened them.', 'answer' => 'The 2 leads are open.', 'open' => ['/admin/workspace/leads/1', '/admin/workspace/leads/2']]]]))]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Find the 2 best leads and open each one', 'page' => pilotPage()])->assertOk()->assertJson(['open' => ['/admin/workspace/leads/1', '/admin/workspace/leads/2']]);
    Http::assertSent(fn ($r) => str_contains(json_encode($r['messages']), 'opens several records'));
});

it('takes no for an answer on an on-screen step too', function () {
    pilotAi();
    Http::fake(['api.mistral.ai/*' => Http::response(pilotTurn([['finish', ['headline' => 'Left it as it was.', 'answer' => 'OK, I did not save it.']]]))]);
    $no = ['action' => ['type' => 'click', 'target' => 3, 'text' => '', 'url' => ''], 'result' => 'the user said no; do not try this again'];

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.pilot'), ['goal' => 'Click save on the form', 'page' => pilotPage(), 'done' => [$no]])->assertOk()->assertJson(['action' => ['type' => 'done']]);
    Http::assertSent(fn ($r) => ! collect($r['tools'] ?? [])->contains(fn ($t) => in_array($t['function']['name'], ['propose_change', 'screen_action'], true)));
});
