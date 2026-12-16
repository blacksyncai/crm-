<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Services\ParallelDialer;
use Webkul\Workspace\Services\Plivo;

uses(DatabaseTransactions::class);
beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
    Queue::fake();
    Http::preventStrayRequests();
    config(['workspace.mailboxes.plivo' => ['auth_id' => 'TESTPARALLEL', 'auth_token' => 'test-secret']]);
    Http::fake(fn ($r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/Number/') ? Http::response(['objects' => [['number' => '14155550100']], 'meta' => ['next' => null]]) : Http::response(['request_uuid' => 'provider-request'], 201));
    test()->actingAs(getDefaultAdmin(), 'user');
    app(Plivo::class)->savePreferences(getDefaultAdmin()->id, ['caller_id' => '+14155550100', 'mode' => 'browser', 'record' => false]);
});

function parallelLeads(int $count = 5, $user = null): array
{
    $user ??= getDefaultAdmin();
    $pipeline = app(PipelineRepository::class)->getDefaultPipeline();
    $stage = $pipeline->stages()->whereNotIn('code', ['won', 'lost'])->firstOrFail();
    $ids = [];
    for ($i = 0; $i < $count; $i++) {
        $org = Organization::create(['name' => 'Dial company '.$i, 'user_id' => $user->id]);
        $person = Person::create(['name' => 'Dial contact '.$i, 'emails' => [], 'organization_id' => $org->id, 'user_id' => $user->id, 'contact_numbers' => [['value' => '+14155550'.str_pad((string) (101 + $i), 3, '0', STR_PAD_LEFT), 'label' => 'work']]]);
        $ids[] = Lead::create(['title' => 'Parallel test '.$i, 'description' => 'Test', 'lead_value' => 10, 'user_id' => $user->id, 'person_id' => $person->id, 'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stage->id])->id;
    }

    return $ids;
}

function parallelPrepare(array $ids, ?string $key = null)
{
    return test()->postJson(route('admin.workspace.parallel.store'), ['lead_ids' => $ids, 'request_key' => $key ?? (string) Str::uuid()]);
}

function parallelCallback(int $id, string $event, array $payload = [])
{
    return test()->post(app(ParallelDialer::class)->callbackUrl($id, $event), $payload);
}

it('prepares up to ten visible leads without placing browser calls on the server', function () {
    $ids = parallelLeads(10);
    $key = (string) Str::uuid();
    $first = parallelPrepare($ids, $key)->assertOk()->assertJsonPath('mode', 'browser')->assertJsonPath('status', 'ready');
    expect($first->json('targets'))->toHaveCount(10);
    parallelPrepare($ids, $key)->assertOk()->assertJsonPath('id', $first->json('id'));
    expect(Record::where('kind', 'parallel_call')->count())->toBe(1);
    Http::assertNotSent(fn ($r) => $r->method() === 'POST');
    parallelPrepare($ids)->assertStatus(409);
});

it('returns simultaneous dial XML and opens only the provider-confirmed winning record', function () {
    $ids = parallelLeads();
    $id = parallelPrepare($ids)->assertOk()->json('id');
    parallelCallback($id, 'answer', ['CallUUID' => 'agent-call-uuid-12345'])->assertOk()->assertSee('<Dial', false);
    $batch = Record::find($id);
    expect(Communication::where('data->batch_id', $id)->count())->toBe(5);
    $target = $batch->data['targets'][2];
    parallelCallback($id, 'dial', ['DialAction' => 'answer', 'DialBLegTo' => $target['number']])->assertOk();
    expect($batch->fresh()->data['winner'])->toBeNull();
    parallelCallback($id, 'dial', ['DialAction' => 'connected', 'DialBLegTo' => $target['number']])->assertOk();
    test()->getJson(route('admin.workspace.parallel.show', $id))->assertOk()->assertJsonPath('winner.lead_id', $target['lead_id'])->assertJsonPath('winner_url', route('admin.workspace.leads.view', $target['organization_id']));
    expect(Communication::where('data->batch_id', $id)->where('status', 'canceled')->count())->toBe(4);
    parallelCallback($id, 'dial', ['DialAction' => 'connected', 'DialBLegTo' => $batch->data['targets'][3]['number']])->assertOk();
    expect($batch->fresh()->data['winner']['lead_id'])->toBe($target['lead_id']);
    parallelCallback($id, 'end')->assertOk();
    expect($batch->fresh()->status)->toBe('completed');
});

it('rejects duplicate destinations and do not contact numbers before calling', function () {
    $ids = parallelLeads(2);
    $a = Lead::find($ids[0]);
    $b = Lead::find($ids[1]);
    $b->person->update(['contact_numbers' => $a->person->contact_numbers]);
    parallelPrepare($ids)->assertUnprocessable();
    DB::table('workspace_suppressions')->insert(['account_key' => 'crm', 'kind' => 'phone', 'value' => app(ParallelDialer::class)->phone($a->person), 'reason' => 'Test', 'created_at' => now()]);
    parallelPrepare([$ids[0]])->assertUnprocessable();
    expect(Record::where('kind', 'parallel_call')->count())->toBe(0);
    Http::assertNotSent(fn ($r) => $r->method() === 'POST');
});

it('rechecks ownership and suppression when the agent answers', function () {
    $ids = parallelLeads(1);
    $id = parallelPrepare($ids)->assertOk()->json('id');
    DB::table('workspace_suppressions')->insert(['account_key' => 'crm', 'kind' => 'phone', 'value' => Record::find($id)->data['targets'][0]['number'], 'reason' => 'Test', 'created_at' => now()]);
    parallelCallback($id, 'answer', ['CallUUID' => 'agent-call-uuid-12345'])->assertOk()->assertSee('<Hangup/>', false)->assertDontSee('<Dial', false);
    expect(Record::find($id)->status)->toBe('blocked');
});

it('keeps rounds private and forbids cross-owner targets', function () {
    $ids = parallelLeads(1);
    $id = parallelPrepare($ids)->assertOk()->json('id');
    $user = User::create(['name' => 'Other rep', 'email' => uniqid().'@example.test', 'password' => bcrypt('test'), 'status' => 1, 'role_id' => getDefaultAdmin()->role_id, 'view_permission' => 'individual']);
    test()->actingAs($user, 'user');
    test()->getJson(route('admin.workspace.parallel.show', $id))->assertNotFound();
    parallelPrepare($ids)->assertNotFound();
    test()->deleteJson(route('admin.workspace.parallel.stop', $id))->assertNotFound();
});

it('requires signed callbacks and cancels the agent leg without restarting a round', function () {
    $id = parallelPrepare(parallelLeads(1))->assertOk()->json('id');
    test()->post('/workspace-telephony/parallel/'.$id.'/answer', ['CallUUID' => 'agent-call-uuid-12345'])->assertForbidden();
    parallelCallback($id, 'answer', ['CallUUID' => 'agent-call-uuid-12345'])->assertOk();
    test()->deleteJson(route('admin.workspace.parallel.stop', $id))->assertOk();
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/Call/agent-call-uuid-12345/'));
    parallelCallback($id, 'answer', ['CallUUID' => 'agent-call-uuid-12345'])->assertOk()->assertSee('<Hangup/>', false);
    expect(Record::find($id)->status)->toBe('canceled');
});

it('calls the rep phone once in bridge mode before any lead is dialed', function () {
    app(Plivo::class)->savePreferences(getDefaultAdmin()->id, ['caller_id' => '+14155550100', 'mode' => 'bridge', 'my_number' => '+14155550999']);
    $ids = parallelLeads();
    $key = (string) Str::uuid();
    $id = parallelPrepare($ids, $key)->assertOk()->assertJsonPath('mode', 'bridge')->json('id');
    parallelPrepare($ids, $key)->assertOk();
    Http::assertSentCount(3); // Two ownership reads, one request to ring the rep.
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['to'] === '+14155550999' && str_contains($r['answer_url'], '/parallel/'.$id.'/answer'));
    expect(Communication::where('data->batch_id', $id)->count())->toBe(0);
    $xml = parallelCallback($id, 'answer', ['CallUUID' => 'bridge-agent-uuid-123'])->assertOk()->getContent();
    expect(substr_count($xml, '<Number>'))->toBe(5);
});

it('does not retry an unconfirmed provider submission', function () {
    app(Plivo::class)->savePreferences(getDefaultAdmin()->id, ['caller_id' => '+14155550100', 'mode' => 'bridge', 'my_number' => '+14155550999']);
    Http::swap(new Factory);
    $calls = 0;
    Http::fake(function ($r) use (&$calls) {
        if ($r->method() === 'POST') {
            $calls++;
            throw new ConnectionException('Test timeout');
        }

        return Http::response(['objects' => [['number' => '14155550100']], 'meta' => ['next' => null]]);
    });
    $ids = parallelLeads(1);
    $key = (string) Str::uuid();
    parallelPrepare($ids, $key)->assertUnprocessable();
    parallelPrepare($ids, $key)->assertOk()->assertJsonPath('status', 'unconfirmed');
    expect($calls)->toBe(1);
});

it('keeps a failed stop locked until the provider confirms termination', function () {
    $ids = parallelLeads(1);
    $id = parallelPrepare($ids)->assertOk()->json('id');
    parallelCallback($id, 'answer', ['CallUUID' => 'agent-call-uuid-12345'])->assertOk();
    Http::swap(new Factory);
    Http::fake(fn ($r) => $r->method() === 'DELETE' ? Http::response([], 500) : Http::response(['objects' => [['number' => '14155550100']], 'meta' => ['next' => null]]));
    test()->deleteJson(route('admin.workspace.parallel.stop', $id))->assertUnprocessable();
    expect(Record::find($id)->status)->toBe('stopping');
    parallelPrepare($ids)->assertStatus(409);
});

it('preserves the winning call when a connected callback arrives after hangup', function () {
    $id = parallelPrepare(parallelLeads(2))->assertOk()->json('id');
    parallelCallback($id, 'answer', ['CallUUID' => 'agent-call-uuid-12345'])->assertOk();
    $target = Record::find($id)->data['targets'][1];
    parallelCallback($id, 'end')->assertOk();
    parallelCallback($id, 'dial', ['DialAction' => 'connected', 'DialBLegTo' => $target['number']])->assertOk();
    expect(Record::find($id)->status)->toBe('completed');
    expect(Record::find($id)->data['winner']['lead_id'])->toBe($target['lead_id']);
});

it('dials a selected recorded number and rejects an arbitrary override', function () {
    $ids = parallelLeads(1);
    $lead = Lead::find($ids[0]);
    $lead->person->update(['contact_numbers' => [['value' => '+14155550101', 'label' => 'work'], ['value' => '+14155550888', 'label' => 'mobile']]]);
    test()->postJson(route('admin.workspace.parallel.store'), ['lead_ids' => $ids, 'request_key' => (string) Str::uuid(), 'destinations' => [$ids[0] => '+14155550999']])->assertUnprocessable();
    $id = test()->postJson(route('admin.workspace.parallel.store'), ['lead_ids' => $ids, 'request_key' => (string) Str::uuid(), 'destinations' => [$ids[0] => '+14155550888']])->assertOk()->json('id');
    parallelCallback($id, 'answer', ['CallUUID' => 'agent-call-uuid-12345'])->assertOk()->assertSee('<Number>+14155550888</Number>', false)->assertDontSee('<Number>+14155550101</Number>', false);
});
