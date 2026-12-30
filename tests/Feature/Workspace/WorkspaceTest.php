<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Pipeline;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\LeadStatus;
use Webkul\Workspace\Models\SmartView;
use Webkul\Workspace\Repositories\OpportunityProfileRepository;

uses(DatabaseTransactions::class);

/**
 * A user restricted to their own records, with every permission.
 */
function workspaceScopedUser(): User
{
    $role = Role::create([
        'name' => 'workspace-'.uniqid(),
        'description' => 'test',
        'permission_type' => 'all',
    ]);

    return User::create([
        'name' => 'Scoped Rep',
        'email' => uniqid().'@example.com',
        'password' => bcrypt('password'),
        'status' => 1,
        'view_permission' => 'individual',
        'role_id' => $role->id,
    ]);
}

/**
 * A company with one contact and one open opportunity, owned by a user.
 */
function workspaceCompany(?User $owner = null): array
{
    $owner ??= getDefaultAdmin();

    $pipeline = securityTestPipeline();

    $organization = Organization::create([
        'name' => 'Workspace Co '.uniqid(),
        'user_id' => $owner->id,
    ]);

    $person = Person::create([
        'name' => 'Workspace Contact '.uniqid(),
        'emails' => [['value' => uniqid().'@example.invalid', 'label' => 'work']],
        'organization_id' => $organization->id,
        'user_id' => $owner->id,
    ]);

    $lead = Lead::create([
        'title' => 'Workspace Deal '.uniqid(),
        'lead_value' => 2500,
        'user_id' => $owner->id,
        'person_id' => $person->id,
        'lead_pipeline_id' => $pipeline->id,
        'lead_pipeline_stage_id' => $pipeline->stages()->value('id'),
        'lead_source_id' => DB::table('lead_sources')->value('id'),
        'lead_type_id' => DB::table('lead_types')->value('id'),
    ]);

    return [$organization, $person, $lead];
}

it('renders every workspace page for an administrator', function (string $route) {
    [$organization] = workspaceCompany();

    $parameters = $route === 'admin.workspace.leads.view' ? [$organization->id] : [];

    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route($route, $parameters))
        ->assertOk()
        ->assertSee('cw-dock', false);
})->with([
    'inbox' => 'admin.workspace.inbox.index',
    'pipeline' => 'admin.workspace.opportunities.index',
    'opportunity list' => 'admin.workspace.opportunities.list',
    'leads' => 'admin.workspace.leads.index',
    'lead page' => 'admin.workspace.leads.view',
    'contacts' => 'admin.workspace.contacts.index',
    'activities' => 'admin.workspace.activities.index',
    'conversations' => 'admin.workspace.conversations.index',
    'reports' => 'admin.workspace.reports.index',
]);

it('renders every inbox tab and bucket', function (string $tab, string $bucket) {
    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.inbox.index', ['tab' => $tab, 'bucket' => $bucket, 'owner' => 'all']))
        ->assertOk();
})->with(['primary', 'emails', 'calls', 'meetings', 'tasks'])->with(['current', 'future', 'done']);

it('shows an open follow-up linked to a contact in the inbox', function () {
    [$organization, $person] = workspaceCompany();

    $activity = Activity::create([
        'type' => 'call',
        'title' => 'Inbox follow-up '.uniqid(),
        'is_done' => 0,
        'user_id' => getDefaultAdmin()->id,
        'schedule_from' => now()->subHour(),
        'schedule_to' => now(),
    ]);

    $activity->persons()->attach($person->id);

    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.inbox.index', ['tab' => 'calls']))
        ->assertOk()
        ->assertSee($activity->title)
        ->assertSee($organization->name);
});

it('moves an opportunity to another stage of its pipeline', function () {
    [, , $lead] = workspaceCompany();

    $stage = $lead->pipeline->stages()->create([
        'name' => 'Proposal',
        'code' => 'proposal-'.uniqid(),
        'probability' => 50,
        'sort_order' => 99,
    ]);

    test()->actingAs(getDefaultAdmin(), 'user')
        ->putJson(route('admin.workspace.opportunities.stage', $lead->id), ['lead_pipeline_stage_id' => $stage->id])
        ->assertOk()
        ->assertJsonPath('stage.id', $stage->id);

    expect($lead->fresh()->lead_pipeline_stage_id)->toBe($stage->id);
});

it('refuses a stage from a different pipeline', function () {
    [, , $lead] = workspaceCompany();

    $other = Pipeline::create(['name' => 'Other '.uniqid(), 'is_default' => 0, 'rotten_days' => 30]);

    $foreignStage = $other->stages()->create(['name' => 'Elsewhere', 'code' => 'elsewhere', 'probability' => 10, 'sort_order' => 1]);

    test()->actingAs(getDefaultAdmin(), 'user')
        ->putJson(route('admin.workspace.opportunities.stage', $lead->id), ['lead_pipeline_stage_id' => $foreignStage->id])
        ->assertNotFound();
});

it('does not let a scoped user move someone else\'s opportunity', function () {
    [, , $lead] = workspaceCompany();

    test()->actingAs(workspaceScopedUser(), 'user')
        ->putJson(route('admin.workspace.opportunities.stage', $lead->id), ['lead_pipeline_stage_id' => $lead->lead_pipeline_stage_id])
        ->assertUnauthorized();
});

it('creates a lead with its first contact and opportunity', function () {
    securityTestPipeline();

    $status = LeadStatus::query()->orderBy('sort_order')->skip(2)->first();

    $name = 'New Workspace Lead '.uniqid();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.leads.store'), [
            'name' => $name,
            'status_id' => $status->id,
            'contact_name' => 'Robin Castillo',
            'contact_email' => 'robin@example.invalid',
            'contact_phone' => '+1 555 0100',
            'opportunity_title' => 'Pilot',
            'opportunity_value' => 4800,
        ])
        ->assertOk()
        ->assertJsonStructure(['redirect']);

    $organization = Organization::query()->where('name', $name)->firstOrFail();

    $person = $organization->persons()->firstOrFail();

    expect($person->name)->toBe('Robin Castillo')
        ->and(Lead::query()->where('person_id', $person->id)->value('lead_value'))->toEqual(4800)
        ->and(DB::table('workspace_organization_statuses')->where('organization_id', $organization->id)->value('lead_status_id'))->toBe($status->id);
});

it('rejects a lead whose company name is taken', function () {
    [$organization] = workspaceCompany();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.leads.store'), ['name' => $organization->name])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

it('sets and clears a lead status', function () {
    [$organization] = workspaceCompany();

    $status = LeadStatus::query()->first();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->putJson(route('admin.workspace.leads.status', $organization->id), ['status_id' => $status->id])
        ->assertOk();

    expect(DB::table('workspace_organization_statuses')->where('organization_id', $organization->id)->value('lead_status_id'))->toBe($status->id);

    test()->actingAs(getDefaultAdmin(), 'user')
        ->putJson(route('admin.workspace.leads.status', $organization->id), ['status_id' => null])
        ->assertOk();

    expect(DB::table('workspace_organization_statuses')->where('organization_id', $organization->id)->exists())->toBeFalse();
});

it('filters the lead list by status', function () {
    [$customer] = workspaceCompany();
    [$prospect] = workspaceCompany();

    $status = LeadStatus::query()->first();

    DB::table('workspace_organization_statuses')->insert([
        'organization_id' => $customer->id,
        'lead_status_id' => $status->id,
    ]);

    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.leads.index', ['status' => $status->id, 'q' => 'Workspace Co']))
        ->assertOk()
        ->assertSee($customer->name)
        ->assertDontSee($prospect->name);
});

it('skips leads outside the user\'s scope in a mass status change', function () {
    $user = workspaceScopedUser();

    [$own] = workspaceCompany($user);
    [$foreign] = workspaceCompany();

    $status = LeadStatus::query()->first();

    test()->actingAs($user, 'user')
        ->postJson(route('admin.workspace.leads.mass_status'), [
            'indices' => [$own->id, $foreign->id],
            'status_id' => $status->id,
        ])
        ->assertOk()
        ->assertJsonPath('updated', 1);

    expect(DB::table('workspace_organization_statuses')->where('organization_id', $own->id)->exists())->toBeTrue()
        ->and(DB::table('workspace_organization_statuses')->where('organization_id', $foreign->id)->exists())->toBeFalse();
});

it('hides another user\'s lead page from a scoped user', function () {
    [$organization] = workspaceCompany();

    test()->actingAs(workspaceScopedUser(), 'user')
        ->get(route('admin.workspace.leads.view', $organization->id))
        ->assertUnauthorized();
});

it('logs a call against a contact and opportunity', function () {
    [$organization, $person, $lead] = workspaceCompany();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.activities.store'), [
            'type' => 'call',
            'is_done' => 1,
            'comment' => 'Talked pricing.',
            'person_id' => $person->id,
            'lead_id' => $lead->id,
        ])
        ->assertOk();

    $activity = Activity::query()->latest('id')->firstOrFail();

    expect($activity->type)->toBe('call')
        ->and((int) $activity->is_done)->toBe(1)
        ->and(DB::table('person_activities')->where(['activity_id' => $activity->id, 'person_id' => $person->id])->exists())->toBeTrue()
        ->and(DB::table('lead_activities')->where(['activity_id' => $activity->id, 'lead_id' => $lead->id])->exists())->toBeTrue();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.leads.view', $organization->id))
        ->assertOk()
        ->assertSee('Talked pricing.');
});

it('requires a comment for a note', function () {
    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.activities.store'), ['type' => 'note'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('comment');
});

it('does not attach activities to another user\'s contact', function () {
    [, $person] = workspaceCompany();

    test()->actingAs(workspaceScopedUser(), 'user')
        ->postJson(route('admin.workspace.activities.store'), [
            'type' => 'note',
            'comment' => 'Not mine.',
            'person_id' => $person->id,
        ])
        ->assertUnauthorized();
});

it('marks a follow-up done and snoozes another', function () {
    $make = fn () => Activity::create([
        'type' => 'call',
        'title' => 'Follow-up',
        'is_done' => 0,
        'user_id' => getDefaultAdmin()->id,
        'schedule_from' => now()->subHour(),
        'schedule_to' => now()->subMinutes(30),
    ]);

    $done = $make();
    $snoozed = $make();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->putJson(route('admin.workspace.activities.complete', $done->id))
        ->assertOk();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->putJson(route('admin.workspace.activities.snooze', $snoozed->id), ['until' => 'tomorrow'])
        ->assertOk();

    $snoozed->refresh();

    expect((int) $done->fresh()->is_done)->toBe(1)
        ->and($snoozed->schedule_from->isTomorrow())->toBeTrue()
        ->and((int) $snoozed->schedule_from->diffInMinutes($snoozed->schedule_to))->toBe(30);
});

it('saves only known filters on a smart view and lets only its owner delete it', function () {
    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.smart_views.store'), [
            'name' => 'Hot customers',
            'entity' => 'leads',
            'filters' => ['status' => '4', 'q' => 'realty', 'evil' => 'x'],
        ])
        ->assertOk()
        ->assertJsonStructure(['url']);

    $view = SmartView::query()->where('name', 'Hot customers')->latest('id')->firstOrFail();

    expect($view->filters)->toBe(['status' => '4', 'q' => 'realty']);

    test()->actingAs(workspaceScopedUser(), 'user')
        ->deleteJson(route('admin.workspace.smart_views.delete', $view->id))
        ->assertUnauthorized();

    test()->actingAs(getDefaultAdmin(), 'user')
        ->deleteJson(route('admin.workspace.smart_views.delete', $view->id))
        ->assertOk();

    expect(SmartView::query()->find($view->id))->toBeNull();
});

it('searches only within the user\'s scope', function () {
    [$foreign] = workspaceCompany();

    $user = workspaceScopedUser();

    [$own] = workspaceCompany($user);

    $response = test()->actingAs($user, 'user')
        ->getJson(route('admin.workspace.search', ['q' => 'Workspace Co']))
        ->assertOk();

    $titles = collect($response->json('data'))->pluck('title');

    expect($titles)->toContain($own->name)
        ->and($titles)->not->toContain($foreign->name);
});

it('denies the workspace to a role without its permission', function () {
    $role = Role::create([
        'name' => 'no-workspace-'.uniqid(),
        'description' => 'test',
        'permission_type' => 'custom',
        'permissions' => ['dashboard'],
    ]);

    $user = User::create([
        'name' => 'No Workspace',
        'email' => uniqid().'@example.com',
        'password' => bcrypt('password'),
        'status' => 1,
        'view_permission' => 'global',
        'role_id' => $role->id,
    ]);

    test()->actingAs($user, 'user')
        ->get(route('admin.workspace.leads.index'))
        ->assertUnauthorized();
});

it('filters the daily plan without showing future or completed work', function () {
    $make = fn ($title, $date, $done = 0) => Activity::create([
        'type' => 'lunch', 'title' => $title, 'is_done' => $done,
        'user_id' => getDefaultAdmin()->id, 'schedule_from' => $date,
        'schedule_to' => $date?->copy()->addMinutes(30),
    ]);
    $overdue = $make('Plan overdue', now()->subDays(2));
    $today = $make('Plan today', now());
    $future = $make('Plan upcoming', now()->addDays(3));
    $unscheduled = $make('Plan unscheduled', null);
    $done = $make('Plan finished', now()->subDays(2), 1);

    foreach (['overdue' => $overdue, 'today' => $today, 'unscheduled' => $unscheduled] as $filter => $expected) {
        $response = test()->actingAs(getDefaultAdmin(), 'user')
            ->get(route('admin.workspace.inbox.index', ['due' => $filter]))
            ->assertOk()->assertSee($expected->title);
        foreach ([$overdue, $today, $future, $unscheduled, $done] as $record) {
            if ($record->id !== $expected->id) {
                $response->assertDontSee($record->title);
            }
        }
    }
});

it('keeps daily plan counts inside the user data scope', function () {
    $user = workspaceScopedUser();
    foreach ([$user, getDefaultAdmin()] as $owner) {
        Activity::create([
            'type' => 'call', 'title' => 'Scoped plan '.$owner->id, 'is_done' => 0,
            'user_id' => $owner->id, 'schedule_from' => now()->subDays(2),
            'schedule_to' => now()->subDays(2)->addMinutes(30),
        ]);
    }
    test()->actingAs($user, 'user')
        ->get(route('admin.workspace.inbox.index', ['owner' => 'all']))
        ->assertOk()->assertViewHas('summary', fn ($summary) => $summary['overdue'] === 1);
});

it('creates a quick follow-up with a default thirty minute duration', function () {
    test()->actingAs(getDefaultAdmin(), 'user')
        ->postJson(route('admin.workspace.activities.store'), [
            'type' => 'lunch', 'title' => 'Prepare proposal',
            'schedule_from' => now()->addDay()->format('Y-m-d H:i:s'),
        ])->assertOk();
    $activity = Activity::query()->where('title', 'Prepare proposal')->latest('id')->firstOrFail();
    expect((int) $activity->is_done)->toBe(0)
        ->and((int) $activity->schedule_from->diffInMinutes($activity->schedule_to))->toBe(30);
});

it('uses an opportunity probability override including zero in weighted pipeline totals', function () {
    [$company,$person,$lead] = workspaceCompany();
    $stage = $lead->stage;
    $stage->update(['code' => 'test-open', 'probability' => 50]);
    app(OpportunityProfileRepository::class)->create(['lead_id' => $lead->id, 'probability' => 0, 'currency' => 'USD']);
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.opportunities.index', ['pipeline' => $lead->lead_pipeline_id]))->assertOk()->assertViewHas('totals', fn ($totals) => (float) $totals['weighted'] === 0.0);
    app(OpportunityProfileRepository::class)->getModel()->newQuery()->where('lead_id', $lead->id)->update(['probability' => 30]);
    test()->get(route('admin.workspace.opportunities.index', ['pipeline' => $lead->lead_pipeline_id]))->assertOk()->assertViewHas('totals', fn ($totals) => (float) $totals['weighted'] === 750.0);
});

it('gives each board column its own count, value and weighted total, with every card loaded', function () {
    [, $person, $lead] = workspaceCompany();
    $stages = $lead->pipeline->stages()->orderBy('sort_order')->get();
    $first = $stages[0];
    $second = $stages[1];
    $first->update(['probability' => 40]);
    $second->update(['probability' => 80]);
    Lead::create(['title' => 'Board second '.uniqid(), 'lead_value' => 1000, 'user_id' => $lead->user_id, 'person_id' => $person->id,
        'lead_pipeline_id' => $lead->lead_pipeline_id, 'lead_pipeline_stage_id' => $second->id,
        'lead_source_id' => $lead->lead_source_id, 'lead_type_id' => $lead->lead_type_id]);
    $override = Lead::create(['title' => 'Board override '.uniqid(), 'lead_value' => 500, 'user_id' => $lead->user_id, 'person_id' => $person->id,
        'lead_pipeline_id' => $lead->lead_pipeline_id, 'lead_pipeline_stage_id' => $second->id,
        'lead_source_id' => $lead->lead_source_id, 'lead_type_id' => $lead->lead_type_id]);
    app(OpportunityProfileRepository::class)->create(['lead_id' => $override->id, 'probability' => 10, 'currency' => 'USD']);

    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.opportunities.index', ['pipeline' => $lead->lead_pipeline_id]))
        ->assertOk()
        ->assertViewHas('columns', function ($columns) use ($first, $second) {
            $byStage = $columns->keyBy(fn ($column) => $column['stage']->id);
            $one = $byStage[$first->id];
            $two = $byStage[$second->id];

            return $one['count'] === 1 && (float) $one['value'] === 2500.0 && $one['weighted'] === 1000.0
                && $two['count'] === 2 && (float) $two['value'] === 1500.0 && $two['weighted'] === 850.0
                && $two['leads']->every(fn ($card) => $card->relationLoaded('person') && $card->relationLoaded('stage'))
                && $byStage->except([$first->id, $second->id])->every(fn ($column) => $column['count'] === 0 && $column['leads']->isEmpty());
        });
});
