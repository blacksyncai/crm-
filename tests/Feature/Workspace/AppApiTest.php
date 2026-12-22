<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\Communication;

uses(DatabaseTransactions::class);

function appApiKey(bool $write = true, string $scope = 'global'): array
{
    $role = Role::create(['name' => 'app-'.uniqid(), 'description' => 'test', 'permission_type' => 'all', 'permissions' => null]);
    $user = User::create(['name' => 'App User '.uniqid(), 'email' => uniqid('app-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => $scope, 'role_id' => $role->id]);
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.mcp.create'), ['name' => 'BlackSync app', 'write' => $write ? 1 : 0])->assertOk();
    $key = session('mcp_new_key');
    auth()->guard('user')->logout();

    return [$user, $key];
}

function appApi(string $key, string $method, string $uri, array $body = [])
{
    return test()->withHeader('Authorization', 'Bearer '.$key)->json($method, '/api/v1/'.$uri, $body);
}

it('rejects requests without a valid token', function () {
    $this->getJson('/api/v1/me')->assertStatus(401)->assertJson(['error' => 'invalid_token']);
    $this->withHeader('Authorization', 'Bearer bsmcp_aaaaaaaaaaaaaaaaaaaa_'.str_repeat('b', 64))->getJson('/api/v1/pipelines')->assertStatus(401);
});

it('describes the connected user and workspace, and lists pipelines with stages', function () {
    [$user, $key] = appApiKey();
    $pipeline = securityTestPipeline();

    appApi($key, 'GET', 'me')->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('scopes', ['read', 'write'])
        ->assertJsonPath('workspace.api_base', url('/api/v1'));

    $pipelines = appApi($key, 'GET', 'pipelines')->assertOk()->json('pipelines');
    $found = collect($pipelines)->firstWhere('id', $pipeline->id);
    expect($found)->not->toBeNull()->and($found['stages'])->not->toBeEmpty();
});

it('records a call from the app, creates the contact and deal, and updates it on retry', function () {
    [$user, $key] = appApiKey();
    $pipeline = securityTestPipeline();
    $stage = $pipeline->stages()->whereNotIn('code', ['won', 'lost'])->orderBy('sort_order')->skip(1)->first() ?? $pipeline->stages()->first();
    $phone = '+1415555'.random_int(1000, 9999);

    $response = appApi($key, 'POST', 'calls', [
        'external_id' => 'call_'.uniqid(),
        'direction' => 'outbound',
        'status' => 'completed',
        'started_at' => '2026-12-18T15:04:00Z',
        'duration_seconds' => 184,
        'from_number' => '+18005550100',
        'to_number' => $phone,
        'recording_url' => 'https://recordings.example.test/r/1.mp3',
        'transcript' => "Agent: Hi, is this Dana?\nDana: Yes.",
        'summary' => 'Dana wants a quote for 12 seats.',
        'outcome' => 'interested',
        'next_steps' => ['Send quote'],
        'agent_name' => 'Ava',
        'contact' => ['name' => 'Dana Whitfield', 'company' => 'Whitfield Dental '.uniqid(), 'email' => uniqid('dana-').'@example.test'],
        'pipeline' => ['pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'value' => 4200],
        'follow_up' => ['title' => 'Send Dana the quote', 'due_at' => '2026-12-22'],
    ])->assertCreated();

    $data = $response->json();
    expect($data['action'])->toBe('created')
        ->and($data['contact']['created'])->toBeTrue()
        ->and($data['opportunity']['stage_id'])->toBe($stage->id)
        ->and($data['opportunity']['value'])->toEqual(4200)
        ->and($data['follow_up_task_id'])->toBeInt()
        ->and($data['call']['summary'])->toBe('Dana wants a quote for 12 seats.')
        ->and($data['call']['duration_seconds'])->toBe(184);

    $person = Person::findOrFail($data['contact']['id']);
    expect($person->organization_id)->toBe($data['company_id'])
        ->and(Lead::findOrFail($data['opportunity']['id'])->person_id)->toBe($person->id);

    $call = Communication::findOrFail($data['id']);
    expect($call->kind)->toBe('call')->and($call->direction)->toBe('outgoing')->and($call->body)->toContain('Dana: Yes.')
        ->and($call->created_at->utc()->toIso8601String())->toBe('2026-12-18T15:04:00+00:00');

    // A retry with the same external_id updates the call instead of duplicating anything.
    $retry = appApi($key, 'POST', 'calls', ['external_id' => $data['call']['external_id'], 'outcome' => 'booked', 'follow_up' => ['title' => 'Duplicate task']])->assertOk()->json();
    expect($retry['action'])->toBe('updated')->and($retry['id'])->toBe($data['id'])
        ->and($retry['call']['outcome'])->toBe('booked')
        ->and($retry['call']['outcome_code'])->toBe('meeting_booked')
        ->and($retry['call']['summary'])->toBe('Dana wants a quote for 12 seats.')
        ->and($retry['follow_up_task_id'])->toBe($data['follow_up_task_id']);
    expect(Communication::where('request_key', 'app:'.$data['call']['external_id'])->count())->toBe(1)
        ->and(Person::where('organization_id', $data['company_id'])->count())->toBe(1);

    appApi($key, 'GET', 'calls/'.$data['call']['external_id'])->assertOk()->assertJsonPath('transcript', "Agent: Hi, is this Dana?\nDana: Yes.");
    expect(collect(appApi($key, 'GET', 'calls?only_app=true&company_id='.$data['company_id'])->assertOk()->json('data'))->pluck('id')->all())->toBe([$data['id']]);

    // The call shows on the company profile.
    $this->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $data['company_id']))->assertOk()->assertSee('Dana wants a quote for 12 seats.');
});

it('matches an existing contact by phone and moves their open deal instead of creating one', function () {
    [$user, $key] = appApiKey();
    $pipeline = securityTestPipeline();
    $stages = $pipeline->stages()->orderBy('sort_order')->get();
    $organization = Organization::create(['name' => 'Harbor Labs '.uniqid(), 'user_id' => $user->id]);
    $person = Person::create(['name' => 'Lee Park', 'organization_id' => $organization->id, 'user_id' => $user->id, 'emails' => [], 'contact_numbers' => [['value' => '(212) 555-'.random_int(1000, 9999), 'label' => 'work']]]);
    $deal = Lead::create(['title' => 'Harbor deal', 'person_id' => $person->id, 'user_id' => $user->id, 'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stages->first()->id, 'lead_value' => 100, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'status' => 1]);
    $won = $stages->firstWhere('code', 'won');

    $data = appApi($key, 'POST', 'calls', [
        'external_id' => 'call_'.uniqid(), 'direction' => 'inbound', 'from_number' => '1'.preg_replace('/\D/', '', $person->contact_numbers[0]['value']),
        'pipeline' => ['pipeline_id' => $pipeline->id, 'stage' => 'won'],
    ])->assertCreated()->json();

    expect($data['contact'])->toMatchArray(['id' => $person->id, 'created' => false])
        ->and($data['opportunity']['id'])->toBe($deal->id)
        ->and($data['opportunity']['stage_id'])->toBe($won->id)
        ->and($data['call']['direction'])->toBe('inbound')
        ->and(Lead::where('person_id', $person->id)->count())->toBe(1);

    $queue = appApi($key, 'GET', 'radar?query='.urlencode('Lee Park'))->assertOk()->json('data');
    expect(collect($queue)->firstWhere('contact_id', $person->id)['last_call_at'])->not->toBeNull();
    expect(collect(appApi($key, 'GET', 'radar?query='.urlencode('Lee Park').'&not_called_days=1')->json('data'))->pluck('contact_id'))->not->toContain($person->id);
});

it('keeps read-only keys from writing and reports errors as JSON with status codes', function () {
    [, $key] = appApiKey(write: false);

    appApi($key, 'POST', 'calls', ['external_id' => 'x-1', 'to_number' => '+14155550199'])->assertForbidden()->assertJsonPath('error', 'forbidden');
    [, $writer] = appApiKey();
    appApi($writer, 'POST', 'calls', ['direction' => 'sideways'])->assertStatus(422)->assertJsonPath('error', 'invalid_request');
    appApi($writer, 'GET', 'contacts/999999999')->assertNotFound();
    appApi($writer, 'POST', 'calls', ['external_id' => 'x-2', 'to_number' => '+14155550198', 'recording_url' => 'http://insecure.test/a.mp3'])->assertStatus(422);
});
