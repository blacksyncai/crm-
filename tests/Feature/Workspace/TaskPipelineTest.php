<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Webkul\Activity\Models\Activity;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\TaskPipeline;
use Webkul\Workspace\Models\TaskState;
use Webkul\Workspace\Repositories\TaskPipelineRepository;

uses(DatabaseTransactions::class);

function pipelineBoard(array $query = []): array
{
    return test()->actingAs(getDefaultAdmin(), 'user')->getJson(route('admin.workspace.tasks.board', $query + ['assignee' => 'all']))->assertOk()->json();
}

function makeBoard(string $name = 'TP Board', array $stages = [['name' => 'Requested'], ['name' => 'Working'], ['name' => 'Delivered', 'done' => true]]): array
{
    return test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.pipelines.store'), ['name' => $name, 'stages' => $stages])->assertOk()->json('pipeline');
}

it('creates the three default boards once, the first time Tasks opens, and never again', function () {
    TaskPipeline::query()->delete();
    DB::table('workspace_records')->where('external_key', TaskPipelineRepository::SEEDED)->delete();

    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.tasks.index'))->assertOk()->assertSee('ws-board-modal', false);
    expect(TaskPipeline::query()->orderBy('position')->pluck('name')->all())->toBe(['Client work', 'Sales and follow-up', 'Admin work']);

    TaskPipeline::query()->delete();
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.tasks.index'))->assertOk();
    expect(TaskPipeline::query()->count())->toBe(0);
});

it('leaves existing tasks on the General board', function () {
    $id = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'TP Old task', 'status' => 'in_progress'])->assertOk()->json('id');
    makeBoard();

    $card = collect(pipelineBoard()['cards'])->firstWhere('id', $id);
    expect($card['pipeline_id'])->toBeNull()->and($card['column'])->toBe('in_progress')
        ->and(collect(pipelineBoard()['columns']['in_progress'])->pluck('id'))->toContain($id);
});

it('adds a task to a board column, moves it across and finishes it on the done column', function () {
    $board = makeBoard();
    [$first, $middle, $done] = array_column($board['stages'], 'key');

    $id = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'TP Build the site', 'pipeline_id' => $board['id'], 'stage' => $middle])->assertOk()->json('id');
    $card = collect(pipelineBoard()['cards'])->firstWhere('id', $id);
    expect($card['pipeline_id'])->toBe($board['id'])->and($card['column'])->toBe($middle)->and($card['status'])->toBe('in_progress');
    expect(collect(pipelineBoard()['columns'])->flatten(1)->pluck('id'))->not->toContain($id);

    $moved = test()->actingAs(getDefaultAdmin(), 'user')->putJson(route('admin.workspace.tasks.move', $id), ['pipeline_id' => $board['id'], 'column' => $done])->assertOk()->json();
    expect($moved['earned'])->toBeGreaterThan(0)->and((bool) Activity::find($id)->is_done)->toBeTrue();
    expect(collect(pipelineBoard()['cards'])->firstWhere('id', $id)['column'])->toBe($done);

    test()->actingAs(getDefaultAdmin(), 'user')->putJson(route('admin.workspace.tasks.move', $id), ['pipeline_id' => $board['id'], 'column' => $first])->assertOk();
    expect((bool) Activity::find($id)->is_done)->toBeFalse()->and(TaskState::where('activity_id', $id)->value('points_awarded'))->toBeNull();
});

it('renames a board and its columns, and puts tasks from a removed column in the first one', function () {
    $board = makeBoard();
    [$first, $middle] = array_column($board['stages'], 'key');
    $id = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'TP Waiting', 'pipeline_id' => $board['id'], 'stage' => $middle])->assertOk()->json('id');

    $saved = test()->actingAs(getDefaultAdmin(), 'user')->putJson(route('admin.workspace.tasks.pipelines.update', $board['id']), ['name' => 'TP Client work', 'stages' => [
        ['key' => $first, 'name' => 'New request'], ['name' => 'Shipped', 'done' => true],
    ]])->assertOk()->json('pipeline');

    expect($saved['name'])->toBe('TP Client work')->and($saved['stages'][0])->toBe(['key' => $first, 'name' => 'New request', 'done' => false]);
    expect(collect(pipelineBoard()['cards'])->firstWhere('id', $id)['column'])->toBe($first);
});

it('refuses a board with one column or two done columns', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.pipelines.store'), ['name' => 'TP', 'stages' => [['name' => 'Only']]])->assertStatus(422);
    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.pipelines.store'), ['name' => 'TP', 'stages' => [['name' => 'A', 'done' => true], ['name' => 'B', 'done' => true]]])->assertStatus(422);
});

it('deleting a board keeps its tasks and moves them to General', function () {
    $board = makeBoard();
    $id = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'TP Keep me', 'pipeline_id' => $board['id']])->assertOk()->json('id');

    test()->actingAs(getDefaultAdmin(), 'user')->deleteJson(route('admin.workspace.tasks.pipelines.delete', $board['id']))->assertOk();

    expect(Activity::find($id))->not->toBeNull()->and(TaskPipeline::find($board['id']))->toBeNull();
    $card = collect(pipelineBoard()['cards'])->firstWhere('id', $id);
    expect($card['pipeline_id'])->toBeNull()->and($card['column'])->toBe('todo');
});

it('moves a task to another board from the edit form', function () {
    $board = makeBoard();
    $id = test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'TP Move me'])->assertOk()->json('id');

    test()->actingAs(getDefaultAdmin(), 'user')->putJson(route('admin.workspace.tasks.update', $id), ['pipeline_id' => $board['id']])->assertOk();
    $card = collect(pipelineBoard()['cards'])->firstWhere('id', $id);
    expect($card['pipeline_id'])->toBe($board['id'])->and($card['column'])->toBe($board['stages'][0]['key']);
});

it('only lets people who can edit tasks change boards', function () {
    $role = Role::create(['name' => 'tp-'.uniqid(), 'description' => 't', 'permission_type' => 'custom', 'permissions' => ['workspace']]);
    $viewer = User::create(['name' => 'TP Viewer', 'email' => uniqid('tp-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);

    test()->actingAs($viewer, 'user')->postJson(route('admin.workspace.tasks.pipelines.store'), ['name' => 'TP', 'stages' => [['name' => 'A'], ['name' => 'B']]])->assertStatus(401);
    expect(TaskPipeline::query()->where('name', 'TP')->exists())->toBeFalse();
});

it('renames an untouched Backend board from the first release to Admin work', function () {
    $board = TaskPipeline::query()->create(['name' => 'Backend, production and engineering', 'stages' => TaskPipelineRepository::stages(['Backlog', 'In progress', 'In review', 'Shipped'])]);
    $kept = TaskPipeline::query()->create(['name' => 'Backend, production and engineering', 'stages' => TaskPipelineRepository::stages(['Ideas', 'Done'])]);

    (require base_path('packages/Webkul/Workspace/src/Database/Migrations/2026_12_24_000003_rename_engineering_task_board.php'))->up();

    expect($board->fresh()->name)->toBe('Admin work')->and(array_column($board->fresh()->stages, 'name'))->toBe(['To do', 'In progress', 'Waiting', 'Done'])
        ->and($kept->fresh()->name)->toBe('Admin work')->and(array_column($kept->fresh()->stages, 'name'))->toBe(['Ideas', 'Done']);
});
