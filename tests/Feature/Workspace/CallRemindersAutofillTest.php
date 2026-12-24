<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Jobs\AutofillLead;
use Webkul\Workspace\Platform\CallRecordings;
use Webkul\Workspace\Platform\LeadAutofill;
use Webkul\Workspace\Services\WebsiteScanner;

uses(DatabaseTransactions::class);

function zzCompany(): array
{
    $org = DB::table('organizations')->insertGetId(['name' => 'Zz Recording Co '.uniqid(), 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()]);
    $person = DB::table('persons')->insertGetId(['name' => 'Zz Person', 'organization_id' => $org, 'emails' => '[]', 'contact_numbers' => '[]', 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()]);

    return [$org, $person];
}

it('reads recording links under any common key and knows when a signed link has run out', function () {
    expect(CallRecordings::pick(['playback_url' => 'https://blacksync.si/api/recordings/x?exp=1&sig=a']))->toBe('https://blacksync.si/api/recordings/x?exp=1&sig=a')
        ->and(CallRecordings::pick(['recording' => ['url' => 'https://cdn.example.com/a.mp3']]))->toBe('https://cdn.example.com/a.mp3')
        ->and(CallRecordings::pick(['recording_url' => 'http://insecure.example.com/a.mp3']))->toBeNull()
        ->and(CallRecordings::usable('https://blacksync.si/api/recordings/x?exp='.(time() + 3600)))->toBeTrue()
        ->and(CallRecordings::usable('https://blacksync.si/api/recordings/x?exp='.(time() - 10)))->toBeFalse()
        ->and(CallRecordings::callId(['external_id' => 'blacksync-call-D06A01EF-9564-46e6-a4f6-4cb7b14a858a']))->toBe('d06a01ef-9564-46e6-a4f6-4cb7b14a858a');
});

it('stores the playback link blacksync.si sends and plays it through the CRM', function () {
    Queue::fake();
    [$user, $token] = bscToken();
    $person = bsc($token, 'POST', 'persons', ['name' => 'Rec Client', 'contact_numbers' => ['+1415556'.random_int(1000, 9999)], 'organization_name' => 'Rec Co '.uniqid()])->json('data');
    $link = 'https://blacksync.si/api/recordings/d06a01ef-9564-46e6-a4f6-4cb7b14a858a?exp='.(time() + 86400).'&sig=abc';
    $call = bsc($token, 'POST', 'activities', [
        'type' => 'call', 'external_id' => 'blacksync-call-d06a01ef-9564-46e6-a4f6-4cb7b14a858a', 'person_id' => $person['id'], 'title' => 'AI call',
        'playback_url' => $link, 'additional' => ['outcome' => 'interested', 'summary' => 'Wants a demo.', 'connected' => true],
    ])->assertCreated()->json('data');

    expect(json_decode(DB::table('activities')->where('id', $call['id'])->value('additional'), true)['recording_url'])->toBe($link);
    Queue::assertPushed(AutofillLead::class);

    $companyId = Person::find($person['id'])->organization_id;
    $this->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $companyId))->assertOk()
        ->assertSee(route('admin.workspace.calls.recording', ['id' => $call['id']]), false)->assertSee('Remind me');
    $this->get(route('admin.workspace.calls.recording', ['id' => $call['id']]))->assertRedirect($link);
});

it('says what was added when a task is saved from a lead', function () {
    [$org, $person] = zzCompany();
    $this->actingAs(getDefaultAdmin(), 'user');
    $response = $this->postJson(route('admin.workspace.activities.store'), ['type' => 'lunch', 'title' => 'Send pricing', 'organization_id' => $org, 'person_id' => $person, 'schedule_from' => now()->addDay()->format('Y-m-d\TH:i')])->assertOk();
    expect($response->json('message'))->toContain('Task added: "Send pricing"')->toContain('due');
    $this->get(route('admin.workspace.leads.view', $org))->assertOk()->assertSee('Send pricing')->assertSee('Add task')->assertSee('Fill from calls');
});

it('fills only empty About this lead fields from the calls and keeps what a person typed', function () {
    [$org] = zzCompany();
    DB::table('workspace_lead_profiles')->updateOrInsert(['organization_id' => $org], ['data' => json_encode(['current_crm' => 'Typed by rep']), 'lifecycle' => 'prospect', 'created_at' => now(), 'updated_at' => now()]);
    $activity = DB::table('activities')->insertGetId(['type' => 'call', 'title' => 'AI call', 'comment' => 'They use Follow Up Boss and have 4 agents in Austin.', 'is_done' => 1, 'user_id' => getDefaultAdmin()->id, 'additional' => json_encode(['summary' => 'Team of 4 in Austin.']), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('workspace_organization_activities')->insert(['organization_id' => $org, 'activity_id' => $activity]);

    $ai = Mockery::mock(Mistral::class);
    $ai->shouldReceive('configured')->andReturn(true);
    $ai->shouldReceive('json')->once()->andReturn(['current_crm' => 'Follow Up Boss', 'team_size' => '4', 'city' => 'Austin', 'made_up_key' => 'x']);
    $scanner = Mockery::mock(WebsiteScanner::class);
    $scanner->shouldReceive('host')->andReturn(null);
    $scanner->shouldReceive('domainFor')->andReturn(null);
    $result = (new LeadAutofill($ai, $scanner))->fill($org, true);

    $data = json_decode(DB::table('workspace_lead_profiles')->where('organization_id', $org)->value('data'), true);
    expect($result['filled'])->toEqualCanonicalizing(['team_size', 'city'])
        ->and($data['current_crm'])->toBe('Typed by rep')->and($data['team_size'])->toBe('4')->and($data['city'])->toBe('Austin')
        ->and($data)->not->toHaveKey('made_up_key');
});
