<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Platform\CallOutcomes;
use Webkul\Workspace\Platform\SalesSchedule;

uses(DatabaseTransactions::class);

function convoUser(string $scope = 'global'): User
{
    $role = Role::create(['name' => 'cv-'.uniqid(), 'description' => 'test', 'permission_type' => 'all', 'permissions' => null]);

    return User::create(['name' => 'Rep '.uniqid(), 'email' => uniqid('cv-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => $scope, 'role_id' => $role->id]);
}

function convoLead(User $user, string $name, string $person, string $number): int
{
    $org = DB::table('organizations')->insertGetId(['name' => $name, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('persons')->insert(['name' => $person, 'organization_id' => $org, 'user_id' => $user->id, 'job_title' => 'Owner', 'emails' => '[]',
        'contact_numbers' => json_encode([['value' => $number, 'label' => 'work']]), 'created_at' => now(), 'updated_at' => now()]);

    return $org;
}

function convoCall(User $user, int $org, array $attributes = []): Communication
{
    return Communication::query()->create($attributes + ['request_key' => uniqid('test:'), 'organization_id' => $org, 'user_id' => $user->id, 'kind' => 'call',
        'direction' => 'incoming', 'status' => 'completed', 'from_number' => '+15125550177', 'to_number' => '+14155550100', 'body' => '', 'data' => []]);
}

it('shows who is calling: the lead, its owner, open deals, the last call and the next task', function () {
    $user = convoUser();
    $org = convoLead($user, 'Caller Roofing Test', 'Dana Caller', '+15125550177');
    $earlier = convoCall($user, $org, ['direction' => 'outgoing', 'data' => ['analysis' => ['summary' => 'Wants a quote for three crews.']]]);
    CallOutcomes::set($earlier, 'callback_requested', 'ai');
    convoCall($user, $org); // the ringing call, already logged
    $task = DB::table('activities')->insertGetId(['title' => 'Send the quote', 'type' => 'call', 'is_done' => 0, 'user_id' => $user->id, 'schedule_from' => now()->addDay(), 'schedule_to' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('workspace_organization_activities')->insert(['organization_id' => $org, 'activity_id' => $task]);

    test()->actingAs($user, 'user')->getJson(route('admin.workspace.phone.caller', ['number' => '+1 (512) 555-0177']))
        ->assertOk()
        ->assertJson(['known' => true, 'name' => 'Dana Caller', 'title' => 'Owner', 'company' => 'Caller Roofing Test', 'owner' => $user->name,
            'lead_url' => route('admin.workspace.leads.view', $org),
            'last_call' => ['outcome' => 'Call back later', 'summary' => 'Wants a quote for three crews.'],
            'next_task' => ['title' => 'Send the quote']]);
});

it('shows a number with no contact as an unknown caller, and hides leads outside the rep\'s scope', function () {
    $user = convoUser();
    test()->actingAs($user, 'user')->getJson(route('admin.workspace.phone.caller', ['number' => '+13105550111']))
        ->assertOk()->assertJson(['known' => false, 'number' => '+13105550111']);

    $other = convoUser();
    convoLead($other, 'Someone Else Co', 'Hidden Person', '+13105550122');
    test()->actingAs(convoUser('individual'), 'user')->getJson(route('admin.workspace.phone.caller', ['number' => '+13105550122']))
        ->assertOk()->assertJson(['known' => false])->assertJsonMissing(['name' => 'Hidden Person']);

    test()->actingAs($user, 'user')->getJson(route('admin.workspace.phone.caller', ['number' => 'abc']))->assertStatus(422);
});

it('lists every call, voicemail and text in one feed, with filters and scoping', function () {
    $user = convoUser('individual');
    $org = convoLead($user, 'Feed Lead Test', 'Riley Feed', '+15125550177');
    convoCall($user, $org, ['direction' => 'outgoing', 'to_number' => '+15125550177', 'data' => ['analysis' => ['summary' => 'Booked a demo for Thursday.']]]);
    convoCall($user, $org, ['status' => 'missed', 'data' => ['recording_url' => 'https://example.test/vm.mp3', 'duration_seconds' => 21]]);
    convoCall($user, convoLead($user, 'Inbound +13105550133', '+13105550133', '+13105550133'), ['status' => 'no-answer', 'from_number' => '+13105550133']);
    convoCall($user, $org, ['kind' => 'sms', 'direction' => 'outbound', 'status' => 'delivered', 'to_number' => '+15125550177', 'body' => 'See you Thursday!']);
    $stranger = convoUser();
    convoCall($stranger, convoLead($stranger, 'Not Mine Co', 'Private Person', '+15125550188'), ['from_number' => '+15125550188']);

    $as = test()->actingAs($user, 'user');
    $as->get(route('admin.workspace.conversations.index'))->assertOk()
        ->assertSee('Riley Feed')->assertSee('Booked a demo for Thursday.')->assertSee('Voicemail')->assertSee('See you Thursday!')
        ->assertSee('+1 310-555-0133')->assertSee('No contact')->assertDontSee('Private Person');
    $as->get(route('admin.workspace.conversations.index', ['channel' => 'voicemail']))->assertOk()->assertSee('Voicemail')->assertDontSee('See you Thursday!')->assertDontSee('+1 310-555-0133');
    $as->get(route('admin.workspace.conversations.index', ['channel' => 'missed']))->assertOk()->assertSee('+1 310-555-0133')->assertDontSee('Booked a demo');
    $as->get(route('admin.workspace.conversations.index', ['channel' => 'texts']))->assertOk()->assertSee('See you Thursday!')->assertDontSee('Booked a demo');
    $as->get(route('admin.workspace.conversations.index', ['q' => '555-0133']))->assertOk()->assertSee('+1 310-555-0133')->assertDontSee('See you Thursday!');
    $as->get(route('admin.workspace.conversations.index', ['channel' => 'email']))->assertOk()->assertSee('Email folders', false);
});

it('puts upcoming sales calls and meetings, call results and untouched leads on the dashboard', function () {
    $user = convoUser('individual');
    $org = convoLead($user, 'Meeting Lead Test', 'Sam Meet', '+15125550199');
    foreach ([['Demo with Sam', 'meeting', 3, 'https://meet.google.com/abc-defg-hij'], ['Old meeting', 'meeting', -3, null], ['Lunch', 'lunch', 4, null]] as [$title, $type, $hours, $location]) {
        $id = DB::table('activities')->insertGetId(['title' => $title, 'type' => $type, 'is_done' => 0, 'user_id' => $user->id, 'location' => $location, 'schedule_from' => now()->addHours($hours), 'schedule_to' => now()->addHours($hours)->addMinutes(45), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('workspace_organization_activities')->insert(['organization_id' => $org, 'activity_id' => $id]);
    }
    CallOutcomes::set(convoCall($user, $org, ['direction' => 'outgoing']), 'meeting_booked', 'user');
    convoCall($user, $org, ['status' => 'missed']);
    $fresh = DB::table('organizations')->insertGetId(['name' => 'Nobody Called Yet Co', 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

    $data = (new SalesSchedule)->data([$user->id]);

    expect(collect($data['upcoming'])->pluck('title')->all())->toBe(['Demo with Sam'])
        ->and($data['upcoming'][0])->toMatchArray(['owner' => $user->name, 'lead' => 'Meeting Lead Test', 'minutes' => 45, 'join_url' => 'https://meet.google.com/abc-defg-hij'])
        ->and($data['calls'])->toMatchArray(['total' => 2, 'inbound' => 1, 'booked' => 1])
        ->and($data['calls']['missed'])->toHaveCount(1)
        ->and(collect($data['untouched']['items'])->pluck('name')->all())->toContain('Nobody Called Yet Co')->not->toContain('Meeting Lead Test');

    test()->actingAs($user, 'user')->get(route('admin.dashboard.index'))->assertOk()->assertSee('Demo with Sam');
});
