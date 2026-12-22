<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Lead\Repositories\StageRepository;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

uses(DatabaseTransactions::class);

function pipelineInput(): array
{
    return ['name' => 'Pipeline '.uniqid(), 'rotten_days' => 14, 'stages' => [['name' => 'Prospect', 'type' => 'open', 'probability' => 20], ['name' => 'Customer', 'type' => 'won', 'probability' => 10], ['name' => 'Lost', 'type' => 'lost', 'probability' => 90]]];
}

it('creates a real pipeline with ordered stages and canonical outcome probabilities', function () {
    test()->actingAs(getDefaultAdmin(), 'user');
    test()->get(route('admin.workspace.pipelines.index'))->assertOk()->assertSee('New pipeline');
    $data = pipelineInput();
    test()->post(route('admin.workspace.pipelines.store'), $data)->assertRedirect();
    $pipeline = app(PipelineRepository::class)->findOneByField('name', $data['name']);
    expect($pipeline->stages->pluck('probability')->all())->toBe([20, 100, 0]);
    expect($pipeline->stages->pluck('sort_order')->all())->toBe([1, 2, 3]);
    expect($pipeline->is_default)->toBeFalsy();
});

it('reorders and renames stages without replacing their IDs', function () {
    test()->actingAs(getDefaultAdmin(), 'user');
    $data = pipelineInput();
    test()->post(route('admin.workspace.pipelines.store'), $data)->assertRedirect();
    $pipeline = app(PipelineRepository::class)->findOneByField('name', $data['name']);
    $ids = $pipeline->stages->pluck('id')->all();
    foreach ($data['stages'] as $index => &$row) {
        $row['id'] = $ids[$index];
    }
    unset($row);
    $data['stages'][0]['name'] = 'Qualified';
    $data['stages'] = array_reverse($data['stages']);
    test()->put(route('admin.workspace.pipelines.update', $pipeline->id), $data)->assertRedirect();
    expect($pipeline->fresh()->stages->pluck('id')->all())->toBe(array_reverse($ids));
    expect(app(StageRepository::class)->find($ids[0])->name)->toBe('Qualified');
});

it('rejects stage IDs from another pipeline and leaves both pipelines untouched', function () {
    test()->actingAs(getDefaultAdmin(), 'user');
    $data = pipelineInput();
    test()->post(route('admin.workspace.pipelines.store'), $data)->assertRedirect();
    $pipeline = app(PipelineRepository::class)->findOneByField('name', $data['name']);
    $other = app(StageRepository::class)->getModel()->where('lead_pipeline_id', '<>', $pipeline->id)->firstOrFail();
    $original = $other->getAttributes();
    $data['stages'][0]['id'] = $other->id;
    test()->putJson(route('admin.workspace.pipelines.update', $pipeline->id), $data)->assertUnprocessable();
    expect($other->fresh()->getAttributes())->toBe($original);
    expect($pipeline->fresh()->stages)->toHaveCount(3);
});

it('rejects incomplete outcomes and duplicate stage names', function () {
    test()->actingAs(getDefaultAdmin(), 'user');
    $data = pipelineInput();
    $data['stages'][2]['type'] = 'open';
    test()->postJson(route('admin.workspace.pipelines.store'), $data)->assertUnprocessable();
    $data = pipelineInput();
    $data['stages'][1]['name'] = $data['stages'][0]['name'];
    test()->postJson(route('admin.workspace.pipelines.store'), $data)->assertUnprocessable();
});

it('prevents ordinary reps from managing pipelines', function () {
    $role = Role::create(['name' => uniqid('Rep'), 'description' => 'Rep', 'permission_type' => 'custom', 'permissions' => ['workspace', 'workspace.edit']]);
    $user = User::create(['name' => 'Rep', 'email' => uniqid().'@example.test', 'password' => bcrypt('test-password'), 'status' => 1, 'role_id' => $role->id, 'view_permission' => 'individual']);
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.pipelines.store'), pipelineInput())->assertUnauthorized();
});

it('protects a removed stage referenced by opportunity history', function () {
    test()->actingAs(getDefaultAdmin(), 'user');
    $pipeline = app(PipelineRepository::class)->getDefaultPipeline();
    $stages = $pipeline->stages;
    $extra = app(StageRepository::class)->create(['name' => 'Historical stage', 'code' => 'historical_test', 'probability' => 25, 'sort_order' => 99, 'lead_pipeline_id' => $pipeline->id]);
    $lead = Lead::create(['title' => 'History test', 'description' => 'Test', 'lead_value' => 10, 'user_id' => getDefaultAdmin()->id, 'lead_pipeline_id' => $pipeline->id, 'lead_pipeline_stage_id' => $stages->first()->id]);
    DB::table('workspace_stage_history')->insert(['lead_id' => $lead->id, 'previous_stage_id' => $extra->id, 'new_stage_id' => $stages->first()->id, 'actor' => 'human', 'entered_at' => now()]);
    $data = ['name' => $pipeline->name, 'rotten_days' => 14, 'stages' => $stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'type' => in_array($s->code, ['won', 'lost']) ? $s->code : 'open', 'probability' => $s->probability])->all()];
    test()->putJson(route('admin.workspace.pipelines.update', $pipeline->id), $data)->assertUnprocessable();
    expect($extra->fresh())->not->toBeNull();
});

it('keeps a new stage where it was placed among existing stages', function () {
    test()->actingAs(getDefaultAdmin(), 'user');
    $data = pipelineInput();
    test()->post(route('admin.workspace.pipelines.store'), $data)->assertRedirect();
    $pipeline = app(PipelineRepository::class)->findOneByField('name', $data['name']);
    $rows = $pipeline->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'type' => in_array($s->code, ['won', 'lost']) ? $s->code : 'open', 'probability' => $s->probability])->all();
    array_splice($rows, 1, 0, [['name' => 'Appointment set', 'type' => 'open', 'probability' => 40]]);

    test()->put(route('admin.workspace.pipelines.update', $pipeline->id), ['name' => $data['name'], 'rotten_days' => 14, 'stages' => $rows])
        ->assertRedirect(route('admin.workspace.pipelines.index', ['pipeline' => $pipeline->id]));

    expect($pipeline->fresh()->stages->pluck('name')->all())->toBe(['Prospect', 'Appointment set', 'Customer', 'Lost']);
    test()->get(route('admin.workspace.pipelines.index', ['pipeline' => $pipeline->id]))->assertOk()->assertSee('Appointment set')->assertSee('Save changes');
});
