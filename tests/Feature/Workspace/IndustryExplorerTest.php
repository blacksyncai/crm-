<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Services\IndustryClassifier;
use Webkul\Workspace\Services\IndustryExplorer;

uses(DatabaseTransactions::class);

function industryFixture(?User $owner = null): array
{
    $owner ??= getDefaultAdmin();
    $org = Organization::create(['name' => 'Industry Fixture '.uniqid(), 'user_id' => $owner->id]);
    $person = Person::create(['name' => 'Industry Contact '.uniqid(), 'organization_id' => $org->id, 'user_id' => $owner->id, 'emails' => [['value' => 'industry@example.test', 'label' => 'work']]]);
    $stage = DB::table('lead_pipeline_stages')->whereNotIn('code', ['won', 'lost'])->first();
    $deal = Lead::create(['title' => 'Industry Deal', 'person_id' => $person->id, 'user_id' => $owner->id, 'lead_value' => 2500, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id'), 'lead_pipeline_id' => $stage->lead_pipeline_id, 'lead_pipeline_stage_id' => $stage->id]);
    $industry = app(IndustryRepository::class)->named('Test Industry '.uniqid());
    app(IndustryRepository::class)->assign('organization', $org->id, $industry->id, 'manual', []);

    return [$org, $person, $deal, $industry];
}

it('classifies strong evidence but leaves ambiguous conversation mentions for review', function () {
    $classifier = app(IndustryClassifier::class);
    expect($classifier->classify([['kind' => 'name', 'text' => 'Evergreen Mortgage Group']])['name'])->toBe('Mortgage');
    expect($classifier->classify([['kind' => 'conversation', 'text' => 'Our clients include mortgage and insurance companies']])['name'])->toBeNull();
    expect($classifier->classify([['kind' => 'tag', 'text' => 'Mortgage'], ['kind' => 'tag', 'text' => 'Real Estate']])['name'])->toBeNull();
    expect($classifier->classify([['kind' => 'industry', 'text' => 'Healthcare']])['name'])->toBe('Healthcare');
    expect($classifier->classify([['kind' => 'industry', 'text' => 'Mortgage'], ['kind' => 'industry', 'text' => 'Legal']])['name'])->toBeNull();
    expect($classifier->classify([['kind' => 'description', 'text' => 'An equipment financing provider'], ['kind' => 'conversation', 'text' => 'They provide equipment financing']])['name'])->toBe('Equipment Finance');
});

it('inherits one company industry for contacts and deals without duplicating counts', function () {
    [$org, $person, $deal, $industry] = industryFixture();
    $second = $deal->replicate(['entity']);
    $second->title = 'Second Deal';
    $second->save();
    $explorer = app(IndustryExplorer::class);
    $groups = $explorer->groups(null)->where('industry_id', $industry->id);
    $metrics = $explorer->metrics($groups);
    expect($metrics['leads'])->toBe(1)->and($metrics['contacts'])->toBe(1)->and($metrics['opportunities'])->toBe(2)->and($metrics['pipeline_value'])->toBe(5000.0);
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.industries.index'))->assertOk()->assertSee($industry->name)->assertSee('Industries');
    test()->get(route('admin.workspace.industries.show', $industry->id))->assertOk()->assertSee($org->name);
    test()->get(route('admin.workspace.industries.show', [$industry->id, 'tab' => 'contacts']))->assertOk()->assertSee($person->name)->assertSee('industry@example.test');
    test()->get(route('admin.workspace.industries.show', [$industry->id, 'tab' => 'opportunities']))->assertOk()->assertSee('Second Deal');
});

it('filters actual records by stage source status tag owner contact dates and missing information', function () {
    [$org, $person, $deal, $industry] = industryFixture();
    $explorer = app(IndustryExplorer::class);
    $groups = $explorer->groups(null)->where('industry_id', $industry->id);
    expect($explorer->filter($groups, ['stage' => $deal->lead_pipeline_stage_id, 'source' => $deal->lead_source_id, 'owner' => $org->user_id])->count())->toBe(1);
    expect($explorer->filter($groups, ['stage' => 999999])->count())->toBe(0);
    expect($explorer->filter($groups, ['missing' => 'phone'])->count())->toBe(1);
    expect($explorer->filter($groups, ['missing' => 'email'])->count())->toBe(0);
    expect($explorer->filter($groups, ['last_from' => '2026-01-01'])->count())->toBe(0);
    expect($explorer->filter($groups, ['never_contacted' => 1])->count())->toBe(1);
    DB::table('workspace_lead_labels')->insert(['organization_id' => $org->id, 'label' => 'Priority']);
    $status = DB::table('workspace_lead_statuses')->value('id');
    app(LeadStatusRepository::class)->assign([$org->id], $status);
    $groups = $explorer->groups(null)->where('industry_id', $industry->id);
    expect($explorer->filter($groups, ['tag' => 'Priority', 'status' => $status])->count())->toBe(1);
    expect($explorer->filter($groups, ['tag' => 'Absent'])->count())->toBe(0);
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.industries.show', [$industry->id, 'missing' => 'email']))->assertOk()->assertDontSee($org->name);
    test()->get(route('admin.workspace.industries.show', [$industry->id, 'last_to' => '2026-01-01']))->assertOk();
});

it('bulk assigns tags status and industry atomically while preserving contact and opportunity history', function () {
    [$org, $person, $deal] = industryFixture();
    $before = $person->fresh()->getRawOriginal();
    $beforeDeal = $deal->fresh()->getRawOriginal();
    $target = app(IndustryRepository::class)->named('Healthcare');
    test()->actingAs(getDefaultAdmin(), 'user')->from(route('admin.workspace.industries.index'))->post(route('admin.workspace.industries.bulk'), ['records' => ['organization:'.$org->id, 'organization:'.$org->id], 'set_industry' => 1, 'industry_id' => $target->id, 'add_tags' => 'Priority, Priority, Trial'])->assertRedirect();
    expect(DB::table('workspace_lead_labels')->where('organization_id', $org->id)->count())->toBe(2);
    expect(DB::table('workspace_industry_assignments')->where('entity_type', 'organization')->where('entity_id', $org->id)->value('industry_id'))->toBe($target->id);
    expect($person->fresh()->getRawOriginal())->toBe($before);
    expect($deal->fresh()->getRawOriginal())->toBe($beforeDeal);
    app(IndustryClassifier::class)->run([$org->id]);
    expect(DB::table('workspace_industry_assignments')->where('entity_type', 'organization')->where('entity_id', $org->id)->value('industry_id'))->toBe($target->id);
});

it('keeps industry counts and edits inside owner scope and denies viewer writes', function () {
    [$org, $person, $deal, $industry] = industryFixture();
    $viewerRole = Role::where('name', 'Viewer')->firstOrFail();
    $user = User::create(['name' => 'Industry Viewer', 'email' => uniqid().'@example.test', 'password' => bcrypt('password'), 'role_id' => $viewerRole->id, 'status' => 1, 'view_permission' => 'individual']);
    test()->actingAs($user, 'user')->get(route('admin.workspace.industries.show', $industry->id))->assertOk()->assertDontSee($org->name);
    test()->postJson(route('admin.workspace.industries.bulk'), ['records' => ['organization:'.$org->id], 'set_industry' => 1])->assertUnauthorized();
    $repRole = Role::where('name', 'Sales Rep')->firstOrFail();
    $user->update(['role_id' => $repRole->id]);
    test()->actingAs($user->fresh(), 'user')->postJson(route('admin.workspace.industries.bulk'), ['records' => ['organization:'.$org->id], 'set_industry' => 1])->assertForbidden();
});

it('renames without losing assignments or recreating the previous default industry', function () {
    $repository = app(IndustryRepository::class);
    $classifier = app(IndustryClassifier::class);
    $mortgage = $repository->getModel()->newQuery()->where('classification_key', 'mortgage')->firstOrFail();
    test()->actingAs(getDefaultAdmin(), 'user')->put(route('admin.workspace.industries.update', $mortgage->id), ['name' => 'Mortgage Lending'])->assertRedirect();
    $classifier->seed();
    expect($repository->getModel()->newQuery()->where('normalized_name', 'mortgage')->exists())->toBeFalse();
    expect($repository->find($mortgage->id)->name)->toBe('Mortgage Lending');
    test()->post(route('admin.workspace.industries.store'), ['name' => '  HEALTHCARE  '])->assertRedirect();
    test()->post(route('admin.workspace.industries.store'), ['name' => 'healthcare'])->assertRedirect();
    expect($repository->getModel()->newQuery()->where('normalized_name', 'healthcare')->count())->toBe(1);
});

it('deduplicates linked overdue activities and computes contact dates and won conversion from real records', function () {
    [$org, $person, $deal, $industry] = industryFixture();
    $user = getDefaultAdmin();
    test()->actingAs($user, 'user');
    $activity = Activity::create(['title' => 'Follow up', 'type' => 'call', 'is_done' => 0, 'user_id' => $user->id, 'schedule_from' => now()->subDay(), 'schedule_to' => now()->subDay()->addHour()]);
    DB::table('workspace_organization_activities')->insert(['organization_id' => $org->id, 'activity_id' => $activity->id]);
    DB::table('person_activities')->insert(['person_id' => $person->id, 'activity_id' => $activity->id]);
    DB::table('lead_activities')->insert(['lead_id' => $deal->id, 'activity_id' => $activity->id]);
    $explorer = app(IndustryExplorer::class);
    expect($explorer->metrics($explorer->groups(null)->where('industry_id', $industry->id))['overdue'])->toBe(1);
    $activity->update(['is_done' => 1]);
    $groups = $explorer->groups(null)->where('industry_id', $industry->id);
    expect($explorer->filter($groups, ['last_from' => now()->subDays(2)->toDateString(), 'last_to' => now()->toDateString()])->count())->toBe(1);
    expect($explorer->filter($groups, ['never_contacted' => 1])->count())->toBe(0);
    DB::table('leads')->where('id', $deal->id)->update(['lead_pipeline_stage_id' => DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $deal->lead_pipeline_id)->where('code', 'won')->value('id')]);
    $metrics = $explorer->metrics($explorer->groups(null)->where('industry_id', $industry->id));
    expect($metrics['overdue'])->toBe(0)->and($metrics['conversion'])->toBe(100.0)->and($metrics['win_rate'])->toBe(100.0)->and($metrics['pipeline_value'])->toBe(0);
});

it('shows standalone contacts and shares industry filters across CRM screens', function () {
    [$org,$person,$deal,$industry] = industryFixture();
    $standalone = Person::create(['name' => 'Standalone Industry QA', 'user_id' => getDefaultAdmin()->id, 'emails' => [['value' => 'standalone@example.test', 'label' => 'work']]]);
    app(IndustryRepository::class)->assign('person', $standalone->id, $industry->id, 'manual', []);
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.industries.show', [$industry->id, 'tab' => 'contacts']))->assertOk()->assertSee($standalone->name);
    test()->get(route('admin.workspace.contacts.index', ['industry' => $industry->id]))->assertOk()->assertSee($person->name)->assertSee($standalone->name);
    test()->get(route('admin.workspace.leads.index', ['industry' => $industry->id]))->assertOk()->assertSee($org->name);
    test()->get(route('admin.workspace.opportunities.index', ['pipeline' => $deal->lead_pipeline_id, 'industry' => $industry->id]))->assertOk()->assertSee($org->name);
    test()->get(route('admin.workspace.opportunities.list', ['pipeline' => $deal->lead_pipeline_id, 'industry' => $industry->id]))->assertOk()->assertSee($deal->title);
});

it('backfills existing data idempotently without changing source CRM records', function () {
    [$org,$person,$deal] = industryFixture();
    DB::table('workspace_industry_assignments')->where('entity_type', 'organization')->where('entity_id', $org->id)->delete();
    DB::table('workspace_lead_labels')->insert(['organization_id' => $org->id, 'label' => 'Industry: Dental']);
    $before = [DB::table('organizations')->find($org->id), DB::table('persons')->find($person->id), DB::table('leads')->find($deal->id)];
    $classifier = app(IndustryClassifier::class);
    $classifier->run([$org->id]);
    $classifier->run([$org->id]);
    $assignment = DB::table('workspace_industry_assignments')->where('entity_type', 'organization')->where('entity_id', $org->id);
    expect($assignment->count())->toBe(1);
    expect(app(IndustryRepository::class)->find($assignment->value('industry_id'))->name)->toBe('Dental');
    expect([DB::table('organizations')->find($org->id), DB::table('persons')->find($person->id), DB::table('leads')->find($deal->id)])->toEqual($before);
});
