<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Models\Pipeline;
use Webkul\Workspace\Platform\PipelineRules;

uses(DatabaseTransactions::class);

function prPipeline(string $name, array $stages): array
{
    $pipeline = Pipeline::create(['name' => $name.' '.uniqid(), 'is_default' => 0, 'rotten_days' => 30]);
    $ids = [];
    foreach ($stages as $i => $stage) {
        $ids[$stage] = DB::table('lead_pipeline_stages')->insertGetId(['lead_pipeline_id' => $pipeline->id, 'code' => 'pr_'.uniqid(), 'name' => $stage, 'probability' => 10, 'sort_order' => $i]);
    }

    return [$pipeline->id, $ids];
}

function prDeal(int $pipeline, int $stage): Lead
{
    return Lead::create(['title' => 'Rule deal '.uniqid(), 'user_id' => getDefaultAdmin()->id, 'lead_value' => 0, 'lead_source_id' => DB::table('lead_sources')->value('id'),
        'lead_type_id' => DB::table('lead_types')->value('id'), 'lead_pipeline_id' => $pipeline, 'lead_pipeline_stage_id' => $stage]);
}

beforeEach(fn () => DB::table('workspace_records')->where('kind', PipelineRules::KIND)->delete());

it('moves a deal that lands in a stage into the chosen stage of another pipeline', function () {
    [$agents, $a] = prPipeline('AI agents', ['New', 'Appointment booked']);
    [$smb, $s] = prPipeline('SMB sales', ['Lead', 'Discovery call']);
    $waiting = prDeal($agents, $a['Appointment booked']);

    test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.pipelines.rules.store'), ['from_stage_id' => $a['Appointment booked'], 'to_stage_id' => $s['Discovery call']])->assertSessionHasNoErrors();

    // Deals already sitting there are left alone.
    expect($waiting->fresh()->lead_pipeline_stage_id)->toBe($a['Appointment booked']);

    $deal = prDeal($agents, $a['New']);
    $deal->update(['lead_pipeline_stage_id' => $a['Appointment booked']]);
    expect($deal->fresh())->lead_pipeline_id->toBe($smb)->lead_pipeline_stage_id->toBe($s['Discovery call'])
        ->and(DB::table('workspace_stage_history')->where('lead_id', $deal->id)->where('new_stage_id', $s['Discovery call'])->exists())->toBeTrue();

    // Created straight into the stage (a booking from an AI call) moves too.
    expect(prDeal($agents, $a['Appointment booked'])->fresh()->lead_pipeline_stage_id)->toBe($s['Discovery call'])
        ->and(app(PipelineRules::class)->all()->first()->moved)->toBe(2);
});

it('follows chained rules, refuses loops, and does nothing while paused', function () {
    [$p1, $a] = prPipeline('One', ['A', 'B']);
    [$p2, $b] = prPipeline('Two', ['C', 'D']);
    $rules = app(PipelineRules::class);
    $first = $rules->save($a['B'], $b['C'], null);
    $rules->save($b['C'], $b['D'], null);

    expect(fn () => $rules->save($b['D'], $a['B'], null))->toThrow(ValidationException::class)
        ->and(fn () => $rules->save($a['B'], $b['D'], null))->toThrow(ValidationException::class);

    expect(prDeal($p1, $a['B'])->fresh()->lead_pipeline_stage_id)->toBe($b['D']);

    $rules->toggle($first);
    expect(prDeal($p1, $a['B'])->fresh()->lead_pipeline_stage_id)->toBe($a['B']);
});

it('shows move rules on the pipelines page', function () {
    prPipeline('Shown', ['X', 'Y']);
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.pipelines.index'))->assertOk()->assertSee('Move rules')->assertSee('When a deal lands in');
});

it('moves a deal to any stage of another pipeline from the lead page', function () {
    [$agents, $a] = prPipeline('AI agents', ['New', 'Appointment booked']);
    [$smb, $s] = prPipeline('SMB sales', ['Lead', 'Discovery call']);
    $admin = getDefaultAdmin();
    $company = Organization::create(['name' => 'Move-to Co '.uniqid(), 'user_id' => $admin->id]);
    $person = Person::create(['name' => 'Moe Mover', 'organization_id' => $company->id, 'user_id' => $admin->id, 'emails' => [], 'contact_numbers' => []]);
    $deal = prDeal($agents, $a['Appointment booked']);
    $deal->update(['person_id' => $person->id]);

    test()->actingAs($admin, 'user')->get(route('admin.workspace.leads.view', $company->id))->assertOk()
        ->assertSee('Move to')->assertSee('SMB sales', false);

    test()->put(route('admin.workspace.opportunities.move_to', $deal->id), ['lead_pipeline_stage_id' => $s['Discovery call']])
        ->assertRedirect()->assertSessionHas('success');

    expect($deal->fresh()->lead_pipeline_id)->toBe($smb)
        ->and($deal->fresh()->lead_pipeline_stage_id)->toBe($s['Discovery call'])
        ->and(DB::table('workspace_stage_history')->where('lead_id', $deal->id)->where('new_stage_id', $s['Discovery call'])->exists())->toBeTrue();
});
