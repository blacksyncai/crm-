<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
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

it('researches on the web and lists its sources, within a daily limit', function () {
    Cache::forget('jarvis-searches-'.now()->toDateString());
    config(['workspace.ai.search_daily_limit' => 1]);
    Http::fake([
        'api.mistral.ai/v1/conversations' => Http::response(['outputs' => [
            ['type' => 'tool.execution', 'name' => 'web_search'],
            ['type' => 'message.output', 'content' => [
                ['type' => 'text', 'text' => '- Acme makes roofing tools'],
                ['type' => 'tool_reference', 'title' => 'Acme · About', 'url' => 'https://acme.example.com/about'],
                ['type' => 'tool_reference', 'title' => 'Bad', 'url' => 'javascript:alert(1)'],
            ]],
        ], 'usage' => ['connectors' => ['web_search' => 1]]]),
        'api.mistral.ai/v1/chat/*' => Http::sequence()
            ->push(toolTurn([['web_search', ['query' => 'Acme roofing tools']]]))
            ->push(toolTurn([['web_search', ['query' => 'Acme leadership']]]))
            ->push(textTurn('Acme makes roofing tools. Sources are below.')),
    ]);

    $response = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'research Acme before my call'])
        ->assertOk()->assertJsonPath('type', 'agent');

    $sources = collect($response->json('cards'))->firstWhere('type', 'brief');
    expect($sources['sections'][0]['key'])->toBe('sources')
        ->and(collect($sources['sections'][0]['items'])->pluck('url')->all())->toBe(['https://acme.example.com/about'])
        ->and($response->json('steps'))->toContain('Searched the web: Acme roofing tools');
    // The second search hit the daily limit: only one search was paid for.
    Http::assertSentCount(4);
    expect(collect(Http::recorded())->filter(fn ($r) => str_ends_with($r[0]->url(), '/conversations'))->count())->toBe(1);
});

it('opens the daily brief with today\'s tasks and new replies', function () {
    Http::fake(['api.mistral.ai/*' => Http::response(textTurn('Good morning. Start with the reply.'))]);
    $admin = getDefaultAdmin();
    $lead = brainLead('ZB Reply Co');
    $person = Person::query()->create(['name' => 'Rhea Reply', 'organization_id' => $lead->id, 'user_id' => $admin->id, 'emails' => [['value' => 'rhea@reply.example.com', 'label' => 'work']]]);
    $mailbox = DB::table('workspace_connections')->insertGetId(['user_id' => $admin->id, 'kind' => 'mailbox', 'provider' => 'gmail', 'address' => 'me@test.example.com', 'credentials' => '', 'status' => 'connected', 'created_at' => now(), 'updated_at' => now()]);
    $email = DB::table('emails')->insertGetId(['subject' => 'Re: pricing', 'source' => 'email', 'name' => 'Rhea Reply', 'reply' => 'Can we talk Friday?', 'from' => json_encode(['rhea@reply.example.com']), 'folders' => json_encode(['inbox']), 'person_id' => $person->id, 'is_read' => 0, 'unique_id' => uniqid(), 'message_id' => uniqid().'@t', 'created_at' => now()->subHour(), 'updated_at' => now()]);
    DB::table('workspace_mail_links')->insert(['connection_id' => $mailbox, 'email_id' => $email, 'remote_id' => uniqid(), 'remote_thread_id' => 't'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    $task = Activity::query()->create(['title' => 'Call Rhea back', 'type' => 'call', 'user_id' => $admin->id, 'is_done' => 0, 'schedule_from' => now()->setTime(23, 0), 'schedule_to' => now()->setTime(23, 30)]);

    $brief = app(Agent::class)->briefing($admin, null);
    $sections = collect($brief['sections'])->keyBy('key');

    expect($sections->has('replies'))->toBeTrue()
        ->and($sections['replies']['items'][0]['title'])->toContain('Rhea Reply')
        ->and($sections['replies']['items'][0]['prompt_label'])->toBe('Draft reply')
        ->and(collect($sections['tasks_today']['items'] ?? [])->pluck('title'))->toContain('Call Rhea back');
});

it('streams the answer as it is written, then the whole result', function () {
    $sse = fn (array $chunks) => implode('', array_map(fn ($c) => 'data: '.json_encode($c)."\n\n", $chunks))."data: [DONE]\n\n";
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push($sse([['choices' => [['delta' => ['tool_calls' => [['id' => 'call00001', 'index' => 0, 'function' => ['name' => 'find_deals', 'arguments' => '{"sort":"quiet"}']]]], 'finish_reason' => 'tool_calls']]]]), 200, ['Content-Type' => 'text/event-stream'])
        ->push($sse([
            ['choices' => [['delta' => ['content' => 'Hey! Two deals ']]]],
            ['choices' => [['delta' => ['content' => 'went quiet.']]]],
            ['choices' => [['delta' => [], 'finish_reason' => 'stop']], 'usage' => ['total_tokens' => 300]],
        ]), 200, ['Content-Type' => 'text/event-stream']),
    ]);

    $response = test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.agent.stream'), ['message' => 'which deals went quiet?'], ['Accept' => 'text/event-stream']);
    $response->assertOk();
    $body = $response->streamedContent();
    $events = collect(explode("\n\n", $body))->filter(fn ($b) => str_starts_with($b, 'data:'))->map(fn ($b) => json_decode(substr($b, 5), true))->values();

    expect($events->pluck('t')->unique()->values()->all())->toContain('start', 'step', 'text', 'done')
        ->and($events->where('t', 'text')->pluck('text')->implode(''))->toBe('Hey! Two deals went quiet.')
        ->and($events->last()['reply'])->toBe('Hey! Two deals went quiet.')
        ->and($events->last()['type'])->toBe('agent');
});

it('streams the simple answer when the model fails', function () {
    Http::fake(['api.mistral.ai/*' => Http::response(['message' => 'down'], 500)]);
    $response = test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.agent.stream'), ['message' => 'what needs my attention?'], ['Accept' => 'text/event-stream']);
    $events = collect(explode("\n\n", $response->streamedContent()))->filter(fn ($b) => str_starts_with($b, 'data:'))->map(fn ($b) => json_decode(substr($b, 5), true));

    expect($events->last()['t'])->toBe('done')->and($events->last()['type'])->not->toBe('agent');
});

it('opens pages and leads for the person with a navigate card', function () {
    $lead = brainLead();
    Http::fake(['api.mistral.ai/*' => Http::sequence()
        ->push(toolTurn([['open_page', ['page' => 'lead', 'lead_id' => $lead->id, 'tab' => 'sales']]]))
        ->push(textTurn('Opening the lead.'))
        ->push(toolTurn([['open_page', ['page' => 'calendar']], ['open_page', ['page' => 'lead', 'lead_id' => 999999999]]]))
        ->push(textTurn('Here is your calendar.')),
    ]);

    $first = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'open '.$lead->name.' sales calls'])->assertOk();
    expect($first->json('cards'))->toBe([['type' => 'navigate', 'url' => route('admin.workspace.leads.view', $lead->id).'#sales', 'label' => $lead->name]]);

    $second = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'show my calendar'])->assertOk();
    expect(collect($second->json('cards'))->where('type', 'navigate')->pluck('url')->all())->toBe([route('admin.workspace.calendar.index')])
        ->and(collect(Http::recorded()[3][0]->data()['messages'])->where('role', 'tool')->last()['content'])->toContain('No lead with that id');
});
