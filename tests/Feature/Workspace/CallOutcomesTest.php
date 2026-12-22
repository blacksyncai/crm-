<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Jobs\AnalyzeCall;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Platform\CallOutcomes;

uses(DatabaseTransactions::class);

function outcomeUser(): User
{
    $role = Role::create(['name' => 'co-'.uniqid(), 'description' => 'test', 'permission_type' => 'all', 'permissions' => null]);

    return User::create(['name' => 'Rep '.uniqid(), 'email' => uniqid('co-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);
}

function outcomeCall(User $user, array $attributes = []): Communication
{
    $orgId = DB::table('organizations')->insertGetId(['name' => 'Outcome Co '.uniqid(), 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

    return Communication::query()->create($attributes + ['request_key' => uniqid('test:'), 'organization_id' => $orgId, 'user_id' => $user->id, 'kind' => 'call', 'direction' => 'outgoing',
        'status' => 'completed', 'from_number' => '+15550100001', 'to_number' => '+1555'.random_int(1000000, 9999999), 'body' => '', 'data' => []]);
}

function fakeAnalysis(array $fields): void
{
    config(['workspace.ai.key' => 'test-mistral']);
    Http::swap(new Factory);
    Http::fake(['api.mistral.ai/*' => Http::response(['choices' => [['message' => ['content' => json_encode($fields + ['summary' => 'A short call.', 'outcome' => 'x', 'important_notes' => [], 'next_steps' => []])]]]])]);
}

it('lets the AI pick an outcome from the transcript, with its reason, confidence and callback time', function () {
    $user = outcomeUser();
    $call = outcomeCall($user, ['body' => 'Rep: Hi, is now a good time? Owner: Not really, call me back Thursday at 3.']);
    fakeAnalysis(['outcome_code' => 'callback_requested', 'outcome_reason' => 'Asked to be called back Thursday at 3.', 'outcome_confidence' => 0.92, 'callback_at' => '2027-01-07T15:00:00']);

    (new AnalyzeCall($call->id))->handle(app(Mistral::class));

    $outcome = CallOutcomes::of($call->refresh());
    expect($outcome['code'])->toBe('callback_requested')->and($outcome['source'])->toBe('ai')->and($outcome['confidence'])->toEqual(0.92)
        ->and($outcome['follow_up_at'])->toStartWith('2027-01-07');
    Http::assertSent(fn ($r) => str_contains($r['messages'][0]['content'], 'meeting_booked: Meeting booked'));
});

it('only stops calls when the AI is sure the person asked, and never overrides a person', function () {
    $user = outcomeUser();
    $unsure = outcomeCall($user, ['body' => 'Owner: eh, maybe dont bother me.']);
    fakeAnalysis(['outcome_code' => 'do_not_call', 'outcome_reason' => 'Unclear.', 'outcome_confidence' => 0.5]);
    (new AnalyzeCall($unsure->id))->handle(app(Mistral::class));
    expect(CallOutcomes::of($unsure->refresh())['code'])->toBe('not_interested')
        ->and(DB::table('workspace_suppressions')->where('value', $unsure->to_number)->exists())->toBeFalse();

    $sure = outcomeCall($user, ['body' => 'Owner: Take me off your list and never call this number again.']);
    fakeAnalysis(['outcome_code' => 'do_not_call', 'outcome_reason' => 'Asked never to be called again.', 'outcome_confidence' => 0.97]);
    (new AnalyzeCall($sure->id))->handle(app(Mistral::class));
    expect(CallOutcomes::of($sure->refresh())['code'])->toBe('do_not_call')
        ->and(DB::table('workspace_suppressions')->where('kind', 'phone')->where('value', $sure->to_number)->exists())->toBeTrue();

    // A person's pick stays, even when the AI runs again on a new transcript.
    $mine = outcomeCall($user, ['body' => 'Owner: sounds good, send it over.']);
    CallOutcomes::set($mine, 'interested', 'user', ['set_by' => 'Rep']);
    $mine->update(['body' => 'Owner: sounds good, send it over. Actually no.']);
    fakeAnalysis(['outcome_code' => 'not_interested', 'outcome_confidence' => 0.9]);
    (new AnalyzeCall($mine->id))->handle(app(Mistral::class));
    expect(CallOutcomes::of($mine->refresh())['code'])->toBe('interested');
});

it('marks unanswered calls from the phone network, and the AI can correct a call that was really a voicemail', function () {
    $user = outcomeUser();
    $call = outcomeCall($user, ['status' => 'in-progress']);
    $this->post(URL::signedRoute('workspace.telephony.callback', ['id' => $call->id, 'event' => 'dialed']), ['DialStatus' => 'no-answer']);
    expect(CallOutcomes::of($call->refresh()))->toMatchArray(['code' => 'no_answer', 'source' => 'network']);

    $vm = outcomeCall($user, ['body' => 'You have reached Pat. Leave a message after the tone. Rep: Hi Pat, this is Sam, call me back.']);
    CallOutcomes::set($vm, 'connected', 'network');
    fakeAnalysis(['outcome_code' => 'voicemail_left', 'outcome_confidence' => 0.95, 'outcome_reason' => 'Reached voicemail and left a message.']);
    (new AnalyzeCall($vm->id))->handle(app(Mistral::class));
    expect(CallOutcomes::of($vm->refresh())['code'])->toBe('voicemail_left');
});

it('saves a picked outcome, creates the follow-up task, and shows it on the lead and in reports', function () {
    $user = outcomeUser();
    $this->actingAs($user, 'user');
    $call = outcomeCall($user);

    $recent = $this->getJson(route('admin.workspace.calls.recent'))->assertOk();
    expect($recent->json('call.id'))->toBe($call->id)->and($recent->json('options'))->toHaveKey('Good outcome');

    $due = now()->addDays(2)->setTime(15, 0);
    $this->postJson(route('admin.workspace.calls.outcome', $call->id), ['outcome' => 'callback_requested', 'note' => 'Wants pricing first', 'follow_up_at' => $due->toIso8601String()])
        ->assertOk()->assertJsonPath('outcome.code', 'callback_requested')->assertJsonPath('message', fn ($m) => str_contains($m, 'follow-up task'));

    $outcome = CallOutcomes::of($call->refresh());
    expect($outcome['source'])->toBe('user')->and($outcome['set_by'])->toBe($user->name)->and($outcome['note'])->toBe('Wants pricing first')
        ->and(DB::table('activities')->where('title', 'like', 'Call back Outcome Co%')->exists())->toBeTrue();

    // Once set by a person, the after-call prompt doesn't ask again.
    $this->getJson(route('admin.workspace.calls.recent'))->assertJsonPath('call', null);

    $this->postJson(route('admin.workspace.calls.outcome', $call->id), ['outcome' => 'made_up'])->assertStatus(422);

    $html = $this->get(route('admin.workspace.leads.view', $call->organization_id))->assertOk()->getContent();
    expect($html)->toContain('data-ws-outcome=')->toContain('Call back later')->toContain('Set by '.$user->name);

    $this->get(route('admin.workspace.reports.index'))->assertOk()->assertSee('Call outcomes')->assertSee('Call back later');
});

it('maps outcomes from the calling app and older free-text summaries', function () {
    expect(CallOutcomes::fromText('Not Interested'))->toBe('not_interested')
        ->and(CallOutcomes::fromText('Meeting booked for Tuesday'))->toBe('meeting_booked')
        ->and(CallOutcomes::fromText('DNC'))->toBe('do_not_call')
        ->and(CallOutcomes::fromText('left voicemail'))->toBe('voicemail_left')
        ->and(CallOutcomes::fromText('callback'))->toBe('callback_requested')
        ->and(CallOutcomes::fromText('something odd'))->toBeNull();

    $user = outcomeUser();
    $old = outcomeCall($user, ['data' => ['analysis' => ['summary' => 'x', 'outcome' => 'The owner is interested in a cash offer']]]);
    expect(CallOutcomes::of($old))->toMatchArray(['code' => 'interested', 'legacy' => true]);
});
