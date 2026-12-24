<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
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

    $fields = collect($data['proposal']['fields'])->pluck('value', 'name');
    expect($data['type'])->toBe('action')
        ->and($data['proposal']['action'])->toBe('schedule_follow_up')
        ->and($fields['kind'])->toBe('task')
        ->and($fields['title'])->toBe('Call '.$client->name.' about pricing')
        ->and($fields['date'])->toBe(now()->addDay()->toDateString())
        ->and($data['proposal']['organization_id'])->toBe($client->id)
        ->and(Activity::query()->count())->toBe($before);
});

it('drafts an email for review without sending it', function () {
    $admin = getDefaultAdmin();
    $client = Organization::create(['name' => 'AG Client Dental '.uniqid(), 'user_id' => $admin->id]);
    Person::create(['name' => 'AG Person Dana', 'emails' => [['value' => 'dana@example.test', 'label' => 'work']], 'organization_id' => $client->id, 'user_id' => $admin->id]);
    config(['workspace.ai.key' => 'test-key']);
    // The agent calls draft_email; the draft itself is a second model call; then the agent answers.
    Http::fake(['*' => Http::sequence()
        ->push(['choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [['id' => 'call00001', 'type' => 'function', 'function' => ['name' => 'draft_email', 'arguments' => json_encode(['lead_id' => $client->id, 'instruction' => 'follow up on the quote'])]]]]]]])
        ->push(['choices' => [['message' => ['content' => json_encode(['subject' => 'Your quote', 'body' => 'Hi Dana, following up on the quote.'])]]]])
        ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Here is a draft for Dana. Review it and send it yourself.']]]]),
    ]);
    Mail::fake();

    $data = test()->actingAs($admin, 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'Draft a follow-up email to '.$client->name.' about the quote'])->assertOk()->json();

    expect($data['type'])->toBe('agent')
        ->and($data['cards'][0]['type'])->toBe('draft')
        ->and($data['cards'][0]['draft']['to'])->toBe('dana@example.test')
        ->and($data['cards'][0]['draft']['subject'])->toBe('Your quote')
        ->and($data['cards'][0]['draft']['lead_url'])->toBe(route('admin.workspace.leads.view', $client->id));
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

it('reads the answer of a reasoning model and repairs raw line breaks in JSON', function () {
    config(['workspace.ai.key' => 'test-key']);
    Http::fake(['*' => Http::sequence()
        ->push(['choices' => [['finish_reason' => 'length', 'message' => ['content' => [['type' => 'thinking', 'thinking' => [['type' => 'text', 'text' => 'Let me think']]]]]]]])
        ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => [['type' => 'thinking', 'thinking' => [['type' => 'text', 'text' => 'Done thinking']]], ['type' => 'text', 'text' => "{\"subject\": \"Hi\", \"body\": \"Line one\nLine two\"}"]]]]]]),
    ]);

    $data = app(Mistral::class)->json([['role' => 'user', 'content' => 'x']], ['max_tokens' => 100]);

    expect($data)->toBe(['subject' => 'Hi', 'body' => "Line one\nLine two"]);
    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request['max_tokens'] === 2400 && ! isset($request['_retried']));
});

it('links a task to the contact named in full over a shorter company name', function () {
    agentWithoutAi();
    $admin = getDefaultAdmin();
    Organization::create(['name' => 'AG Client Jo', 'user_id' => $admin->id]);
    $team = Organization::create(['name' => 'AG Client Team '.uniqid(), 'user_id' => $admin->id]);
    Person::create(['name' => 'AG Person AG Client Jo Merrill', 'emails' => [], 'organization_id' => $team->id, 'user_id' => $admin->id]);

    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.agent.ask'), ['message' => 'remind me friday to call AG Person AG Client Jo Merrill'])
        ->assertOk()->assertJsonPath('proposal.organization_id', $team->id)->assertJsonPath('proposal.fields.1.value', 'Call AG Person AG Client Jo Merrill');
});

it('lets the browser speak when no voice key is set', function () {
    config(['workspace.voice.cartesia_key' => null, 'workspace.voice.deepgram_key' => null]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.speak'), ['text' => 'Hello'])->assertNoContent();
    Http::assertNothingSent();
});

it('speaks with Cartesia when its key is set', function () {
    config(['workspace.voice.cartesia_key' => 'test-cartesia', 'workspace.voice.cartesia_voice' => 'voice-1', 'workspace.voice.deepgram_key' => null]);
    Http::fake(['api.cartesia.ai/*' => Http::response('MP3DATA', 200, ['Content-Type' => 'audio/mpeg'])]);

    $response = test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.agent.speak'), ['text' => 'Start with <b>MatrixPin</b>.']);

    $response->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
    expect($response->getContent())->toBe('MP3DATA');
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-cartesia') && $request['transcript'] === 'Start with MatrixPin.' && $request['voice']['id'] === 'voice-1');
});

it('speaks with Deepgram first', function () {
    config(['workspace.voice.deepgram_key' => 'test-deepgram', 'workspace.voice.deepgram_voice' => 'aura-2-draco-en', 'workspace.voice.cartesia_key' => 'test-cartesia']);
    Http::fake(['api.deepgram.com/*' => Http::response('DGMP3', 200, ['Content-Type' => 'audio/mpeg']), 'api.cartesia.ai/*' => Http::response('CARTMP3', 200)]);

    $response = test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.agent.speak'), ['text' => 'Start with <b>MatrixPin</b>.']);
    $response->assertOk()->assertHeader('X-Voice', 'deepgram');
    expect($response->getContent())->toBe('DGMP3');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'v1/speak?model=aura-2-draco-en&encoding=mp3') && $request->hasHeader('Authorization', 'Token test-deepgram') && $request['text'] === 'Start with MatrixPin.');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'cartesia'));
});

it('falls back to Cartesia when Deepgram fails', function () {
    config(['workspace.voice.deepgram_key' => 'test-deepgram', 'workspace.voice.cartesia_key' => 'test-cartesia']);
    Http::fake(['api.deepgram.com/*' => Http::response(['err' => 'x'], 402), 'api.cartesia.ai/*' => Http::response('CARTMP3', 200)]);
    expect(test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.agent.speak'), ['text' => 'Hello'])->getContent())->toBe('CARTMP3');
});

it('falls back to the browser voice when Cartesia fails', function () {
    config(['workspace.voice.cartesia_key' => 'test-cartesia', 'workspace.voice.deepgram_key' => null]);
    Http::fake(['api.cartesia.ai/*' => Http::response(['error' => 'nope'], 401)]);

    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.agent.speak'), ['text' => 'Hello'])->assertNoContent();
});

it('transcribes a voice recording with Mistral, falling back to Cartesia', function () {
    config(['workspace.ai.key' => 'test-mistral', 'workspace.voice.cartesia_key' => 'test-cartesia', 'workspace.voice.deepgram_key' => null]);
    Http::fake([
        'api.mistral.ai/*' => Http::response(['error' => 'down'], 500),
        'api.cartesia.ai/stt' => Http::response(['text' => ' what needs my attention ']),
    ]);
    $audio = UploadedFile::fake()->createWithContent('jarvis.m4a', str_repeat("\0", 2000))->mimeType('audio/mp4');

    test()->withoutMiddleware(ThrottleRequests::class)->actingAs(getDefaultAdmin(), 'user')
        ->post(route('admin.workspace.agent.transcribe'), ['audio' => $audio, 'language' => 'en'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('text', 'what needs my attention');

    Http::assertSent(fn ($r) => str_contains($r->url(), 'audio/transcriptions'));
    Http::assertSent(fn ($r) => $r->url() === 'https://api.cartesia.ai/stt' && $r->hasHeader('Cartesia-Version'));
});

it('transcribes with Deepgram first when its key is set', function () {
    config(['workspace.ai.key' => 'test-mistral', 'workspace.voice.deepgram_key' => 'test-deepgram']);
    Http::fake(['api.deepgram.com/*' => Http::response(['results' => ['channels' => [['alternatives' => [['transcript' => 'show me my hot leads']]]]]])]);
    $audio = UploadedFile::fake()->createWithContent('jarvis.webm', str_repeat("\0", 2000))->mimeType('audio/webm');

    test()->withoutMiddleware(ThrottleRequests::class)->actingAs(getDefaultAdmin(), 'user')
        ->post(route('admin.workspace.agent.transcribe'), ['audio' => $audio, 'language' => 'en'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('text', 'show me my hot leads')->assertJsonPath('engine', 'deepgram');

    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.deepgram.com/v1/listen?') && str_contains($r->url(), 'model=nova-3') && str_contains($r->url(), 'keyterm=Jarvis') && $r->header('Authorization')[0] === 'Token test-deepgram');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'mistral'));
});

it('says plainly when no transcription service can be reached', function () {
    config(['workspace.ai.key' => null, 'workspace.voice.cartesia_key' => null, 'workspace.voice.deepgram_key' => null]);
    $audio = UploadedFile::fake()->createWithContent('jarvis.webm', str_repeat("\0", 2000))->mimeType('audio/webm');

    test()->withoutMiddleware(ThrottleRequests::class)->actingAs(getDefaultAdmin(), 'user')
        ->post(route('admin.workspace.agent.transcribe'), ['audio' => $audio], ['Accept' => 'application/json'])
        ->assertStatus(503);
});
