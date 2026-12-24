<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Webkul\Activity\Models\Activity;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\TaskPipeline;
use Webkul\Workspace\Models\TaskState;

function flagUser(): User
{
    $role = Role::create(['name' => 'flag-'.uniqid(), 'description' => 'test', 'permission_type' => 'all', 'permissions' => []]);

    return User::create(['name' => 'Flag Rep '.uniqid(), 'email' => uniqid('flag-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);
}

function flagCount(int $userId): int
{
    return DB::table('notifications')->where('user_id', $userId)->where('action', 'task_flagged')->count();
}

afterEach(function () {
    $ids = Activity::query()->where('type', 'lunch')->where('title', 'like', 'FL %')->pluck('id');
    DB::table('notifications')->where('action', 'task_flagged')->delete();
    TaskState::query()->whereIn('activity_id', $ids)->delete();
    Activity::query()->whereIn('id', $ids)->delete();
    TaskPipeline::query()->where('name', 'like', 'FL %')->delete();
    User::query()->where('email', 'like', 'flag-%@example.test')->delete();
});

it('alerts the assignee once for urgent and Admin work tasks, even when they created it themselves', function () {
    $me = flagUser();
    $board = fn (string $name) => TaskPipeline::query()->find(test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.tasks.pipelines.store'), ['name' => $name, 'stages' => [['name' => 'To do'], ['name' => 'Done', 'done' => true]]])->assertOk()->json('pipeline.id'));
    $admin = $board('FL Admin work');
    $other = $board('FL Client');
    $store = fn (array $v) => test()->actingAs($me, 'user')->postJson(route('admin.workspace.tasks.store'), $v + ['user_id' => $me->id])->assertOk()->json('id');

    $store(['title' => 'FL Normal', 'pipeline_id' => $other->id]);
    expect(flagCount($me->id))->toBe(0);

    $store(['title' => 'FL Urgent', 'priority' => 'urgent', 'pipeline_id' => $other->id]);
    $store(['title' => 'FL Admin', 'pipeline_id' => $admin->id]);
    expect(flagCount($me->id))->toBe(2);

    $row = DB::table('notifications')->where('user_id', $me->id)->where('action', 'task_flagged')->orderBy('id')->first();
    expect($row->title)->toBe('Urgent · FL Client: FL Urgent');

    // Turning a normal task urgent alerts; saving it again does not.
    $id = $store(['title' => 'FL Later']);
    $state = TaskState::query()->where('activity_id', $id)->first();
    $state->update(['priority' => 'urgent']);
    $state->update(['points' => 40]);
    expect(flagCount($me->id))->toBe(3);
});

it('alerts the new assignee when a flagged task is handed over, and backfills existing tasks once', function () {
    $me = flagUser();
    $them = flagUser();
    $id = test()->actingAs($me, 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'FL Hand over', 'priority' => 'urgent', 'user_id' => $me->id])->assertOk()->json('id');
    Activity::query()->find($id)->update(['user_id' => $them->id]);
    expect(flagCount($them->id))->toBe(1);

    DB::table('notifications')->where('action', 'task_flagged')->delete();
    test()->artisan('workspace:notify-flagged-tasks', ['ids' => [(string) $id]])->assertSuccessful();
    test()->artisan('workspace:notify-flagged-tasks', ['ids' => [(string) $id]])->assertSuccessful();
    expect(flagCount($them->id))->toBe(1);
});
