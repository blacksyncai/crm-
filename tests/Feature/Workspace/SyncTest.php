<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Email\Models\Email;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Models\SyncLink;
use Webkul\Workspace\Sync\SyncManager;

uses(DatabaseTransactions::class);

/**
 * Fake the Close API with two leads, a contact, two opportunities, a note, a task and an email.
 */
function fakeClose(string $suffix): void
{
    $page = fn (array $data) => Http::response(['data' => $data, 'has_more' => false]);

    Http::preventStrayRequests();

    Http::fake([
        'api.close.com/api/v1/me/*' => Http::response(['organizations' => [['name' => 'Close Org '.$suffix]]]),
        'api.close.com/api/v1/user/*' => $page([['id' => 'user_1', 'email' => getDefaultAdmin()->email, 'first_name' => 'A', 'last_name' => 'Dmin']]),
        'api.close.com/api/v1/lead/*' => $page([
            ['id' => 'lead_1', 'display_name' => 'Close Co '.$suffix, 'status_label' => 'Qualified', 'addresses' => [['city' => 'Austin', 'country' => 'US']], 'date_created' => '2024-01-02T10:00:00+00:00'],
            ['id' => 'lead_2', 'display_name' => 'Lonely Co '.$suffix, 'status_label' => 'Fresh Status '.$suffix],
        ]),
        'api.close.com/api/v1/contact/*' => $page([
            ['id' => 'cont_1', 'lead_id' => 'lead_1', 'name' => 'Jane '.$suffix, 'title' => 'CEO', 'emails' => [['email' => "jane-{$suffix}@example.test"]], 'phones' => [['phone' => '+1 555 0100']]],
        ]),
        'api.close.com/api/v1/opportunity/*' => $page([
            ['id' => 'oppo_1', 'lead_id' => 'lead_1', 'contact_id' => 'cont_1', 'user_id' => 'user_1', 'status_type' => 'active', 'status_label' => 'Demo Scheduled', 'pipeline_name' => 'Close Pipe '.$suffix, 'value' => 500000, 'note' => "Big deal\nwith details", 'confidence' => 40],
            ['id' => 'oppo_2', 'lead_id' => 'lead_2', 'contact_id' => null, 'status_type' => 'won', 'status_label' => 'Won', 'pipeline_name' => 'Close Pipe '.$suffix, 'value' => 100000, 'note' => '', 'lead_name' => 'Lonely Co '.$suffix, 'date_won' => '2024-03-01'],
        ]),
        'api.close.com/api/v1/activity/note/*' => $page([
            ['id' => 'acti_n1', 'lead_id' => 'lead_1', 'contact_id' => 'cont_1', 'user_id' => 'user_1', 'note' => 'Discussed pricing '.$suffix, 'date_created' => '2024-05-01T10:00:00+00:00'],
        ]),
        'api.close.com/api/v1/activity/call/*' => $page([]),
        'api.close.com/api/v1/activity/meeting/*' => $page([]),
        'api.close.com/api/v1/task/*' => $page([
            ['id' => 'task_1', 'lead_id' => 'lead_2', 'text' => 'Send contract '.$suffix, 'date' => '2030-01-01', 'is_complete' => false, 'assigned_to' => 'user_1'],
        ]),
        'api.close.com/api/v1/activity/email/*' => $page([
            ['id' => 'acti_e1', 'lead_id' => 'lead_1', 'contact_id' => 'cont_1', 'direction' => 'incoming', 'status' => 'inbox', 'subject' => 'Re: pricing '.$suffix, 'body_text' => 'Looks good', 'sender' => "\"Jane\" <jane-{$suffix}@example.test>", 'to' => ['rep@example.test'], 'date_created' => '2024-05-02T10:00:00+00:00'],
            ['id' => 'acti_e2', 'lead_id' => 'lead_1', 'status' => 'draft', 'subject' => 'Unsent draft'],
        ]),
    ]);
}

function closeIntegration(): Integration
{
    return Integration::create([
        'provider' => 'close',
        'name' => 'Close',
        'credentials' => ['api_key' => 'test-key'],
        'status' => 'idle',
        'user_id' => getDefaultAdmin()->id,
        'created_by' => getDefaultAdmin()->id,
    ]);
}

it('imports companies, contacts, opportunities, activities and emails from Close', function () {
    $suffix = uniqid();

    fakeClose($suffix);

    $run = app(SyncManager::class)->start(closeIntegration(), getDefaultAdmin()->id)->fresh();

    expect($run->status)->toBe('completed')
        ->and($run->stats['companies']['created'])->toBe(2)
        ->and($run->stats['contacts']['created'])->toBe(1)
        ->and($run->stats['deals']['created'])->toBe(2)
        ->and($run->stats['emails']['created'])->toBe(1);

    $organization = Organization::where('name', 'Close Co '.$suffix)->firstOrFail();

    expect($organization->address['city'])->toBe('Austin')
        ->and(DB::table('workspace_organization_statuses')->where('organization_id', $organization->id)->value('lead_status_id'))
        ->toBe(DB::table('workspace_lead_statuses')->where('name', 'Qualified')->value('id'));

    expect(DB::table('workspace_lead_statuses')->where('name', 'Fresh Status '.$suffix)->exists())->toBeTrue();

    $person = Person::where('name', 'Jane '.$suffix)->firstOrFail();

    expect($person->organization_id)->toBe($organization->id)
        ->and($person->emails[0]['value'])->toBe("jane-{$suffix}@example.test")
        ->and($person->job_title)->toBe('CEO');

    $deal = Lead::where('title', 'Big deal')->where('person_id', $person->id)->firstOrFail();

    expect((float) $deal->lead_value)->toBe(5000.0)
        ->and($deal->pipeline->name)->toBe('Close Pipe '.$suffix)
        ->and($deal->stage->name)->toBe('Demo Scheduled')
        ->and($deal->stage->probability)->toBe(40)
        ->and($deal->user_id)->toBe(getDefaultAdmin()->id);

    $lonely = Organization::where('name', 'Lonely Co '.$suffix)->firstOrFail();

    $won = Lead::whereHas('person', fn ($query) => $query->where('organization_id', $lonely->id))->firstOrFail();

    expect($won->stage->code)->toBe('won')
        ->and($won->closed_at)->not->toBeNull();

    $note = Activity::where('comment', 'Discussed pricing '.$suffix)->firstOrFail();

    expect($note->type)->toBe('note')
        ->and(DB::table('person_activities')->where('activity_id', $note->id)->value('person_id'))->toBe($person->id);

    $task = Activity::where('title', 'Send contract '.$suffix)->firstOrFail();

    expect($task->type)->toBe('lunch')
        ->and((int) $task->is_done)->toBe(0)
        ->and(Person::find(DB::table('person_activities')->where('activity_id', $task->id)->value('person_id'))->organization_id)->toBe($lonely->id);

    $email = Email::where('subject', 'Re: pricing '.$suffix)->firstOrFail();

    expect($email->folders)->toBe(['inbox'])
        ->and($email->person_id)->toBe($person->id)
        ->and(Email::where('subject', 'Unsent draft')->exists())->toBeFalse();
});

it('updates instead of duplicating when a sync runs again', function () {
    $suffix = uniqid();

    fakeClose($suffix);

    $integration = closeIntegration();

    app(SyncManager::class)->start($integration, getDefaultAdmin()->id);

    $counts = fn () => [
        Organization::where('name', 'like', "%{$suffix}")->count(),
        Person::where('name', 'like', "%{$suffix}")->count(),
        Lead::whereIn('id', SyncLink::where('integration_id', $integration->id)->where('external_type', 'deal')->pluck('entity_id'))->count(),
        Activity::where('comment', 'like', "%{$suffix}")->orWhere('title', 'like', "%{$suffix}")->count(),
        Email::where('subject', 'like', "%{$suffix}")->count(),
    ];

    $before = $counts();

    $run = app(SyncManager::class)->start($integration->fresh(), getDefaultAdmin()->id, true)->fresh();

    expect($run->status)->toBe('completed')
        ->and($run->total('created'))->toBe(0)
        ->and($counts())->toBe($before);
});

it('links an existing company and contact instead of creating copies', function () {
    $suffix = uniqid();

    $organization = Organization::create(['name' => 'Close Co '.$suffix, 'user_id' => getDefaultAdmin()->id]);

    $person = Person::create([
        'name' => 'Existing Jane',
        'emails' => [['value' => "jane-{$suffix}@example.test", 'label' => 'work']],
        'organization_id' => $organization->id,
    ]);

    fakeClose($suffix);

    app(SyncManager::class)->start(closeIntegration());

    expect(Organization::where('name', 'Close Co '.$suffix)->count())->toBe(1)
        ->and(Person::where('emails', 'like', "%jane-{$suffix}@example.test%")->count())->toBe(1)
        ->and($person->fresh()->name)->toBe('Jane '.$suffix);
});

it('does not notify anyone about records a sync creates', function () {
    $suffix = uniqid();

    fakeClose($suffix);

    $admin = getDefaultAdmin();

    $last = DB::table('notifications')->max('id') ?? 0;

    app(SyncManager::class)->start(closeIntegration(), $admin->id);

    expect(DB::table('notifications')->where('id', '>', $last)->get(['user_id', 'entity_type', 'action'])->map(fn ($row) => (array) $row)->all())
        ->toBe([['user_id' => $admin->id, 'entity_type' => 'workspace', 'action' => 'sync_completed']]);
});

it('marks the run failed with a readable error when the API key is rejected', function () {
    Http::fake(['api.close.com/*' => Http::response(['error' => 'Invalid API key'], 401)]);

    $integration = closeIntegration();

    $run = app(SyncManager::class)->start($integration, getDefaultAdmin()->id)->fresh();

    expect($run->status)->toBe('failed')
        ->and($run->error)->toContain('Close rejected the credentials')
        ->and($integration->fresh()->status)->toBe('failed');
});

it('imports companies, contacts, deals and notes from HubSpot', function () {
    $suffix = uniqid();

    Http::preventStrayRequests();

    Http::fake([
        'api.hubapi.com/crm/v3/owners*' => Http::response(['results' => [['id' => '9', 'email' => getDefaultAdmin()->email]]]),
        'api.hubapi.com/crm/v3/pipelines/deals*' => Http::response(['results' => [[
            'id' => 'default',
            'label' => 'HS Pipe '.$suffix,
            'stages' => [
                ['id' => 's1', 'label' => 'Discovery', 'metadata' => ['isClosed' => 'false', 'probability' => '0.2']],
                ['id' => 's2', 'label' => 'Closed won', 'metadata' => ['isClosed' => 'true', 'probability' => '1.0']],
            ],
        ]]]),
        'api.hubapi.com/crm/v3/objects/companies*' => Http::response(['results' => [
            ['id' => '101', 'properties' => ['name' => 'HS Co '.$suffix, 'hs_lead_status' => 'IN_PROGRESS', 'hubspot_owner_id' => '9', 'city' => 'Berlin']],
        ]]),
        'api.hubapi.com/crm/v3/objects/contacts*' => Http::response(['results' => [
            ['id' => '201', 'properties' => ['firstname' => 'Ann', 'lastname' => $suffix, 'email' => "ann-{$suffix}@example.test"], 'associations' => ['companies' => ['results' => [['id' => '101']]]]],
        ]]),
        'api.hubapi.com/crm/v3/objects/deals*' => Http::response(['results' => [
            ['id' => '301', 'properties' => ['dealname' => 'HS Deal '.$suffix, 'amount' => '1200', 'dealstage' => 's1', 'pipeline' => 'default'], 'associations' => ['companies' => ['results' => [['id' => '101']]], 'contacts' => ['results' => [['id' => '201']]]]],
            ['id' => '302', 'properties' => ['dealname' => 'HS Won '.$suffix, 'amount' => '900', 'dealstage' => 's2', 'pipeline' => 'default'], 'associations' => ['companies' => ['results' => [['id' => '101']]]]],
        ]]),
        'api.hubapi.com/crm/v3/objects/notes*' => Http::response(['results' => [
            ['id' => '401', 'properties' => ['hs_note_body' => '<p>Called <b>Ann</b> '.$suffix.'</p>', 'hs_timestamp' => '2024-04-01T09:00:00Z'], 'associations' => ['contacts' => ['results' => [['id' => '201']]], 'deals' => ['results' => [['id' => '301']]]]],
        ]]),
        'api.hubapi.com/crm/v3/objects/*' => Http::response(['results' => []]),
    ]);

    $integration = Integration::create([
        'provider' => 'hubspot',
        'name' => 'HubSpot',
        'credentials' => ['access_token' => 'pat-test'],
        'user_id' => getDefaultAdmin()->id,
        'created_by' => getDefaultAdmin()->id,
    ]);

    $run = app(SyncManager::class)->start($integration)->fresh();

    expect($run->status)->toBe('completed');

    $organization = Organization::where('name', 'HS Co '.$suffix)->firstOrFail();

    expect(DB::table('workspace_lead_statuses')->where('id', DB::table('workspace_organization_statuses')->where('organization_id', $organization->id)->value('lead_status_id'))->value('name'))->toBe('In Progress');

    $person = Person::where('name', 'Ann '.$suffix)->firstOrFail();

    expect($person->organization_id)->toBe($organization->id);

    $deal = Lead::where('title', 'HS Deal '.$suffix)->firstOrFail();

    expect($deal->person_id)->toBe($person->id)
        ->and($deal->pipeline->name)->toBe('HS Pipe '.$suffix)
        ->and($deal->stage->name)->toBe('Discovery')
        ->and(Lead::where('title', 'HS Won '.$suffix)->firstOrFail()->stage->code)->toBe('won');

    $note = Activity::where('comment', 'like', "%Called Ann {$suffix}%")->firstOrFail();

    expect(DB::table('lead_activities')->where('activity_id', $note->id)->value('lead_id'))->toBe($deal->id);
});

it('imports organizations, persons, deals and activities from Pipedrive', function () {
    $suffix = uniqid();

    $list = fn (array $data) => Http::response(['data' => $data, 'additional_data' => ['pagination' => ['more_items_in_collection' => false]]]);

    Http::preventStrayRequests();

    Http::fake([
        'api.pipedrive.com/v1/users/me*' => Http::response(['data' => ['name' => 'Me', 'company_name' => 'PD Co']]),
        'api.pipedrive.com/v1/users*' => Http::response(['data' => [['id' => 5, 'email' => getDefaultAdmin()->email]]]),
        'api.pipedrive.com/v1/organizations*' => $list([['id' => 1, 'name' => 'PD Org '.$suffix, 'owner_id' => ['id' => 5]]]),
        'api.pipedrive.com/v1/persons*' => $list([['id' => 2, 'name' => 'Pat '.$suffix, 'org_id' => ['value' => 1], 'email' => [['value' => "pat-{$suffix}@example.test"]], 'phone' => [['value' => '123']]]]),
        'api.pipedrive.com/v1/pipelines*' => Http::response(['data' => [['id' => 7, 'name' => 'PD Pipe '.$suffix]]]),
        'api.pipedrive.com/v1/stages*' => Http::response(['data' => [['id' => 70, 'name' => 'Qualified', 'pipeline_id' => 7, 'deal_probability' => 30]]]),
        'api.pipedrive.com/v1/deals*' => $list([
            ['id' => 3, 'title' => 'PD Deal '.$suffix, 'value' => 750, 'status' => 'open', 'stage_id' => 70, 'org_id' => ['value' => 1], 'person_id' => ['value' => 2], 'user_id' => ['id' => 5]],
            ['id' => 4, 'title' => 'PD Lost '.$suffix, 'value' => 50, 'status' => 'lost', 'stage_id' => 70, 'org_id' => 1, 'lost_reason' => 'Budget'],
        ]),
        'api.pipedrive.com/v1/notes*' => $list([['id' => 8, 'content' => 'PD note '.$suffix, 'deal_id' => 3, 'person_id' => 2]]),
        'api.pipedrive.com/v1/activities*' => $list([['id' => 9, 'type' => 'call', 'subject' => 'PD call '.$suffix, 'done' => false, 'due_date' => '2030-02-01', 'due_time' => '15:00', 'person_id' => 2, 'user_id' => 5]]),
    ]);

    $integration = Integration::create([
        'provider' => 'pipedrive',
        'name' => 'Pipedrive',
        'credentials' => ['api_token' => 'pd-test'],
        'user_id' => getDefaultAdmin()->id,
        'created_by' => getDefaultAdmin()->id,
    ]);

    $run = app(SyncManager::class)->start($integration)->fresh();

    expect($run->status)->toBe('completed');

    $deal = Lead::where('title', 'PD Deal '.$suffix)->firstOrFail();

    expect($deal->stage->name)->toBe('Qualified')
        ->and($deal->pipeline->name)->toBe('PD Pipe '.$suffix)
        ->and($deal->person->name)->toBe('Pat '.$suffix);

    $lost = Lead::where('title', 'PD Lost '.$suffix)->firstOrFail();

    expect($lost->stage->code)->toBe('lost')
        ->and($lost->lost_reason)->toBe('Budget');

    $call = Activity::where('title', 'PD call '.$suffix)->firstOrFail();

    expect($call->type)->toBe('call')
        ->and((int) $call->is_done)->toBe(0)
        ->and($call->schedule_from)->not->toBeNull();

    expect(Activity::where('comment', 'PD note '.$suffix)->exists())->toBeTrue();
});

it('connects a CRM from settings after checking the key', function () {
    $suffix = uniqid();

    fakeClose($suffix);

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.settings.integrations.store'), [
            'provider' => 'close',
            'api_key' => 'test-key',
            'auto_sync' => 1,
        ])
        ->assertOk();

    $integration = Integration::latest('id')->firstOrFail();

    expect($integration->name)->toBe('Close Org '.$suffix)
        ->and($integration->credentials)->toBe(['api_key' => 'test-key'])
        ->and($integration->status)->toBe('ok')
        ->and(DB::table('workspace_integrations')->where('id', $integration->id)->value('credentials'))->not->toContain('test-key');

    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.settings.integrations.index'))
        ->assertOk()
        ->assertSee('Close Org '.$suffix)
        ->assertDontSee('test-key');
});

it('refuses to connect with a rejected key', function () {
    Http::fake(['api.close.com/*' => Http::response(['error' => 'Invalid API key'], 401)]);

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.settings.integrations.store'), ['provider' => 'close', 'api_key' => 'bad'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('api_key');
});

it('queues due syncs and skips integrations synced recently', function () {
    $suffix = uniqid();

    fakeClose($suffix);

    $due = closeIntegration();

    $fresh = closeIntegration();
    $fresh->forceFill(['status' => 'ok', 'last_synced_at' => now()])->save();

    $paused = closeIntegration();
    $paused->forceFill(['auto_sync' => false])->save();

    app(SyncManager::class)->dispatchDue();

    expect($due->runs()->count())->toBe(1)
        ->and($fresh->runs()->count())->toBe(0)
        ->and($paused->runs()->count())->toBe(0);
});

it('keeps integrations behind their own permission', function () {
    $role = Role::create([
        'name' => 'rep-'.uniqid(),
        'description' => 'test',
        'permission_type' => 'custom',
        'permissions' => ['workspace', 'workspace.edit'],
    ]);

    $user = User::create([
        'name' => 'Rep',
        'email' => uniqid().'@example.com',
        'password' => bcrypt('password'),
        'status' => 1,
        'view_permission' => 'individual',
        'role_id' => $role->id,
    ]);

    test()->actingAs($user, 'user')->get(route('admin.workspace.settings.integrations.index'))->assertUnauthorized();

    test()->actingAs($user, 'user')->postJson(route('admin.workspace.settings.integrations.store'), ['provider' => 'close', 'api_key' => 'x'])->assertUnauthorized();

    test()->actingAs($user, 'user')->get(route('admin.workspace.settings.index'))->assertRedirect(route('admin.workspace.settings.notifications.edit'));

    test()->actingAs($user, 'user')->get(route('admin.workspace.settings.notifications.edit'))->assertOk();
});
