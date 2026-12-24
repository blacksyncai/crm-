<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\TaskPipeline;
use Webkul\Workspace\Models\TaskState;
use Webkul\Workspace\Repositories\TaskPipelineRepository;

uses(DatabaseTransactions::class);

function mbUser(): User
{
    $role = Role::create(['name' => 'mb-'.uniqid(), 'description' => 'test', 'permission_type' => 'all']);

    return User::create(['name' => 'MB User '.uniqid(), 'email' => uniqid('mb-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);
}

function mbKey(User $user, bool $manage = false): string
{
    test()->actingAs($user, 'user')->postJson(route('admin.workspace.mcp.create'), ['name' => 'Test client'] + ($manage ? ['access' => 'manage'] : ['write' => 1]))->assertOk();
    $key = session('mcp_new_key');
    auth()->guard('user')->logout();

    return $key;
}

function mbTool(string $key, string $name, array $arguments = []): array
{
    $result = test()->withHeader('Authorization', 'Bearer '.$key)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk()->json('result');

    return ['error' => $result['isError'] ?? false, 'text' => $result['content'][0]['text'] ?? null, 'structured' => $result['structuredContent'] ?? null];
}

function seededBoards(): array
{
    app(TaskPipelineRepository::class)->ensureDefaults();
    if (! TaskPipeline::query()->where('name', 'Admin work')->exists()) {
        foreach (TaskPipelineRepository::DEFAULTS as $name => $stages) {
            TaskPipeline::query()->firstOrCreate(['name' => $name], ['stages' => TaskPipelineRepository::stages($stages)]);
        }
    }

    return TaskPipeline::query()->pluck('id', 'name')->all();
}

it('lists task boards with columns and General', function () {
    $boards = seededBoards();
    $key = mbKey(mbUser());

    $list = mbTool($key, 'list_task_boards')['structured']['boards'];
    expect(collect($list)->pluck('name'))->toContain('Client work', 'Sales and follow-up', 'Admin work', 'General')
        ->and(collect($list)->firstWhere('name', 'General')['id'])->toBe(0)
        ->and(collect($list)->firstWhere('name', 'Admin work')['columns'][0]['name'])->toBe('To do');
});

it('creates a task on a board by name, lists by board and moves it between boards', function () {
    $boards = seededBoards();
    $key = mbKey(mbUser());

    $task = mbTool($key, 'create_task', ['title' => 'MB Test NVIDIA releases', 'board' => 'Admin work', 'priority' => 'low'])['structured'];
    expect($task['board'])->toBe('Admin work')->and($task['column'])->toBe('to_do');

    $onAdmin = mbTool($key, 'list_tasks', ['board_id' => $boards['Admin work']])['structured']['data'];
    expect(collect($onAdmin)->pluck('id'))->toContain($task['id']);

    $moved = mbTool($key, 'move_task', ['task_id' => $task['id'], 'board' => 'Sales and follow-up', 'column' => 'contacted'])['structured'];
    expect($moved['changes']['board']['to'])->toBe('Sales and follow-up')->and($moved['changes']['column']['to'])->toBe('contacted');

    $done = mbTool($key, 'move_task', ['task_id' => $task['id'], 'column' => 'done'])['structured'];
    expect($done['changes']['status']['to'])->toBe('done')->and((bool) Activity::find($task['id'])->is_done)->toBeTrue();

    $general = mbTool($key, 'update_task', ['task_id' => $task['id'], 'board_id' => 0])['structured'];
    expect($general['changes']['board']['to'])->toBe('General');
    expect(TaskState::where('activity_id', $task['id'])->value('pipeline_id'))->toBeNull();
});

it('refuses an unknown board or column with a useful message', function () {
    seededBoards();
    $key = mbKey(mbUser());

    expect(mbTool($key, 'create_task', ['title' => 'MB x', 'board' => 'Nope'])['error'])->toBeTrue();
    expect(mbTool($key, 'create_task', ['title' => 'MB x', 'board' => 'Admin work', 'column' => 'nope'])['error'])->toBeTrue();
});

it('creates, renames and deletes a board with confirmation, keeping its tasks', function () {
    seededBoards();
    $key = mbKey(mbUser(), true);

    $board = mbTool($key, 'create_task_board', ['name' => 'MB Hiring', 'columns' => [['name' => 'Applied'], ['name' => 'Interviewing'], ['name' => 'Hired', 'done' => true]]])['structured'];
    expect($board['board']['stages'])->toHaveCount(3);
    $renamed = mbTool($key, 'update_task_board', ['board_id' => $board['id'], 'name' => 'MB Recruiting'])['structured'];
    expect($renamed['changes']['name']['to'])->toBe('MB Recruiting');

    $task = mbTool($key, 'create_task', ['title' => 'MB Call candidate', 'board_id' => $board['id']])['structured'];
    $preview = mbTool($key, 'delete_task_board', ['board_id' => $board['id']])['structured'];
    expect($preview['status'])->toBe('confirmation_required');
    mbTool($key, 'delete_task_board', ['board_id' => $board['id'], 'confirm_token' => $preview['confirm_token']]);

    expect(TaskPipeline::find($board['id']))->toBeNull()->and(Activity::find($task['id']))->not->toBeNull();
});

it('schedules follow-ups on the Sales and follow-up board', function () {
    $boards = seededBoards();
    $user = mbUser();
    $key = mbKey($user);
    $company = Organization::create(['name' => 'MB Co '.uniqid(), 'user_id' => $user->id]);

    $follow = mbTool($key, 'schedule_follow_up', ['company_id' => $company->id, 'in_days' => 2])['structured'];
    expect(TaskState::where('activity_id', $follow['task_id'])->value('pipeline_id'))->toBe($boards['Sales and follow-up']);
});

it('reads integrations, drive syncs and lead routing', function () {
    $key = mbKey(mbUser());

    $hub = mbTool($key, 'list_integrations')['structured'];
    expect(collect($hub['integrations'])->pluck('key'))->toContain('drive', 'email')->and($hub['features'])->toHaveKey('wholesaling');
    expect(mbTool($key, 'list_drive_syncs')['structured'])->toHaveKey('syncs');
    expect(mbTool($key, 'get_lead_routing')['structured'])->toHaveKey('sources');
});

it('puts a task added from a lead page on the chosen board', function () {
    $boards = seededBoards();
    $admin = getDefaultAdmin();
    $company = Organization::create(['name' => 'MB Lead '.uniqid(), 'user_id' => $admin->id]);

    test()->actingAs($admin, 'user')->get(route('admin.workspace.leads.view', $company->id))->assertOk()->assertSee('name="pipeline_id"', false)->assertSee('Board: Client work');

    $id = test()->actingAs($admin, 'user')->postJson(route('admin.workspace.activities.store'), ['type' => 'lunch', 'title' => 'MB Kickoff', 'organization_id' => $company->id, 'pipeline_id' => $boards['Client work'], 'is_done' => 0])
        ->assertOk()->assertSee('on the Client work board', false)->json('id');
    $state = TaskState::where('activity_id', $id)->first();
    expect($state->pipeline_id)->toBe($boards['Client work'])->and($state->stage)->toBe('requested');
});
