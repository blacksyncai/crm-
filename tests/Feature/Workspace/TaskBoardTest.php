<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\TaskState;

function taskUser(string $scope = 'global', array $permissions = ['workspace', 'workspace.edit']): User
{
    $role = Role::create(['name' => 'task-'.uniqid(), 'description' => 'test', 'permission_type' => 'custom', 'permissions' => $permissions]);

    return User::create(['name' => 'Task Rep '.uniqid(), 'email' => uniqid('task-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => $scope, 'role_id' => $role->id]);
}

function createTask(User $actor, array $values = []): int
{
    return test()->actingAs($actor, 'user')->postJson(route('admin.workspace.tasks.store'), $values + ['title' => 'Send the proposal'])
        ->assertOk()->json('id');
}

afterEach(function () {
    $ids = Activity::query()->where('type', 'lunch')->where('title', 'like', 'TB %')->pluck('id');
    DB::table('workspace_organization_activities')->whereIn('activity_id', $ids)->delete();
    TaskState::query()->whereIn('activity_id', $ids)->delete();
    Activity::query()->whereIn('id', $ids)->delete();
    Organization::query()->where('name', 'like', 'TB Client %')->delete();
    $users = User::query()->where('email', 'like', 'task-%@example.test');
    $roles = $users->pluck('role_id');
    DB::table('notifications')->where('entity_type', 'workspace')->where(fn ($query) => $query->whereIn('user_id', $users->pluck('id'))->orWhere('title', 'like', '%TB Client %'))->delete();
    $users->delete();
    Role::query()->whereIn('id', $roles)->delete();
});

it('shows the task board and lists it in the navigation', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.tasks.index'))
        ->assertOk()->assertSee('Leaderboard')->assertSee('data-ws-task-board', false)->assertSee('ws-task-modal', false);
});

it('creates a task for a teammate on a client and shows it in its column', function () {
    $admin = getDefaultAdmin();
    $rep = taskUser();
    $client = Organization::create(['name' => 'TB Client '.uniqid(), 'user_id' => $admin->id]);

    $id = createTask($admin, ['title' => 'TB Call the owner', 'user_id' => $rep->id, 'organization_id' => $client->id, 'due' => now()->toDateString(), 'priority' => 'high', 'status' => 'in_progress']);

    $board = test()->actingAs($admin, 'user')->getJson(route('admin.workspace.tasks.board', ['assignee' => $rep->id]))->assertOk()->json();
    $card = collect($board['columns']['in_progress'])->firstWhere('id', $id);

    expect($card)->not->toBeNull()
        ->and($card['assignee']['id'])->toBe($rep->id)
        ->and($card['client']['id'])->toBe($client->id)
        ->and($card['priority'])->toBe('high')
        ->and($card['points'])->toBe(TaskState::DEFAULT_POINTS['high'])
        ->and($card['due_label'])->toBe('Today');

    $mine = test()->actingAs($rep, 'user')->getJson(route('admin.workspace.tasks.board', ['assignee' => 'me', 'organization_id' => $client->id]))->assertOk()->json('columns.in_progress');
    expect(collect($mine)->pluck('id'))->toContain($id);
});

it('awards points once when a task is finished, with an on-time bonus, and takes them back when reopened', function () {
    $admin = getDefaultAdmin();
    $rep = taskUser();
    $id = createTask($admin, ['title' => 'TB Finish on time', 'user_id' => $rep->id, 'due' => now()->addDay()->toDateString(), 'points' => 10]);

    $done = test()->actingAs($rep, 'user')->putJson(route('admin.workspace.tasks.move', $id), ['status' => 'done', 'order' => [$id]])->assertOk();
    expect($done->json('earned'))->toBe(12)->and($done->json('profile.points'))->toBeGreaterThanOrEqual(12);
    expect(Activity::find($id)->is_done)->toBe(1);

    test()->actingAs($rep, 'user')->putJson(route('admin.workspace.tasks.move', $id), ['status' => 'done'])->assertOk()->assertJsonPath('earned', 0);
    expect((int) TaskState::where('activity_id', $id)->value('points_awarded'))->toBe(12);

    $leaders = test()->actingAs($admin, 'user')->getJson(route('admin.workspace.tasks.board', ['period' => 'week']))->json('leaderboard');
    expect(collect($leaders)->firstWhere('user_id', $rep->id)['points'])->toBe(12);

    test()->actingAs($rep, 'user')->putJson(route('admin.workspace.tasks.move', $id), ['status' => 'in_progress'])->assertOk();
    $state = TaskState::where('activity_id', $id)->first();
    expect($state->points_awarded)->toBeNull()->and($state->status)->toBe('in_progress')->and(Activity::find($id)->is_done)->toBe(0);
});

it('gives no bonus for a late task and awards points when done from the inbox', function () {
    $admin = getDefaultAdmin();
    $id = createTask($admin, ['title' => 'TB Late task', 'due' => now()->subDays(2)->toDateString(), 'points' => 10]);

    test()->actingAs($admin, 'user')->putJson(route('admin.workspace.activities.complete', $id))->assertOk();

    $state = TaskState::where('activity_id', $id)->first();
    expect($state->status)->toBe('done')->and($state->points_awarded)->toBe(10)->and($state->awarded_to)->toBe($admin->id);
});

it('edits and deletes a task', function () {
    $admin = getDefaultAdmin();
    $id = createTask($admin, ['title' => 'TB Draft']);

    test()->actingAs($admin, 'user')->putJson(route('admin.workspace.tasks.update', $id), ['title' => 'TB Renamed', 'priority' => 'urgent', 'points' => 40])->assertOk();
    expect(Activity::find($id)->title)->toBe('TB Renamed')->and(TaskState::where('activity_id', $id)->value('points'))->toBe(40);

    test()->actingAs($admin, 'user')->deleteJson(route('admin.workspace.tasks.delete', $id))->assertOk();
    expect(Activity::find($id))->toBeNull();
});

it('keeps tasks and clients inside what each rep may see', function () {
    $admin = getDefaultAdmin();
    $rep = taskUser('individual');
    $hidden = Organization::create(['name' => 'TB Client hidden '.uniqid(), 'user_id' => $admin->id]);
    $own = Organization::create(['name' => 'TB Client own '.uniqid(), 'user_id' => $rep->id]);
    $adminTask = createTask($admin, ['title' => 'TB Admin only']);

    test()->actingAs($rep, 'user')->putJson(route('admin.workspace.tasks.move', $adminTask), ['status' => 'done'])->assertStatus(401);
    test()->actingAs($rep, 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'TB Sneaky', 'user_id' => $admin->id])->assertStatus(422);
    test()->actingAs($rep, 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'TB Sneaky', 'organization_id' => $hidden->id])->assertStatus(401);

    $names = collect(test()->actingAs($rep, 'user')->getJson(route('admin.workspace.tasks.clients', ['q' => 'TB Client']))->assertOk()->json('data'))->pluck('id');
    expect($names)->toContain($own->id)->not->toContain($hidden->id);

    $board = test()->actingAs($rep, 'user')->getJson(route('admin.workspace.tasks.board', ['assignee' => 'all']))->json('columns');
    expect(collect($board)->flatten(1)->pluck('id'))->not->toContain($adminTask);
});

it('lets view-only users see the board but not change it', function () {
    $viewer = taskUser('global', ['workspace']);

    test()->actingAs($viewer, 'user')->getJson(route('admin.workspace.tasks.board'))->assertOk();
    test()->actingAs($viewer, 'user')->postJson(route('admin.workspace.tasks.store'), ['title' => 'TB Nope'])->assertStatus(401);
});

it('keeps a checklist and comments inside a task, shows progress on the card and tells the assignee about a comment', function () {
    $admin = getDefaultAdmin();
    $rep = taskUser();
    $id = createTask($admin, ['title' => 'TB Checklist task', 'user_id' => $rep->id]);

    test()->postJson(route('admin.workspace.tasks.items.store', $id), ['title' => 'Pull comps'])->assertOk();
    $items = test()->postJson(route('admin.workspace.tasks.items.store', $id), ['title' => 'Send offer'])->assertOk()->json('items');
    test()->putJson(route('admin.workspace.tasks.items.update', $items[0]['id']), ['done' => true])->assertOk()->assertJsonPath('items.0.done', true);

    $card = collect(test()->getJson(route('admin.workspace.tasks.board', ['assignee' => $rep->id]))->json('columns.todo'))->firstWhere('id', $id);
    expect($card['checklist'])->toBe(['done' => 1, 'total' => 2]);

    test()->postJson(route('admin.workspace.tasks.comments.store', $id), ['body' => 'Comps are in the drive'])->assertOk()
        ->assertJsonPath('comments.0.body', 'Comps are in the drive')->assertJsonPath('comments.0.author', $admin->name);
    expect(DB::table('notifications')->where('user_id', $rep->id)->where('title', 'like', '%commented on TB Checklist task%')->exists())->toBeTrue();

    // A rep who can't see the task can't read or add to its thread.
    $other = taskUser('individual');
    test()->actingAs($other, 'user')->getJson(route('admin.workspace.tasks.details', $id))->assertUnauthorized();

    test()->actingAs($admin, 'user')->deleteJson(route('admin.workspace.tasks.delete', $id))->assertOk();
    expect(DB::table('workspace_records')->whereIn('kind', ['task_item', 'task_comment'])->where('data->activity_id', $id)->count())->toBe(0);
});

it('keeps an activity history on a task: created, renamed, reassigned, due date and status moves', function () {
    $admin = getDefaultAdmin();
    $rep = taskUser();
    $id = createTask($admin, ['title' => 'TB History task']);

    test()->putJson(route('admin.workspace.tasks.update', $id), ['title' => 'TB History task v2', 'user_id' => $rep->id, 'due' => '2027-03-04'])->assertOk();
    test()->putJson(route('admin.workspace.tasks.move', $id), ['column' => 'in_progress'])->assertOk();
    test()->postJson(route('admin.workspace.tasks.comments.store', $id), ['body' => 'On it'])->assertOk();

    $feed = collect(test()->getJson(route('admin.workspace.tasks.details', $id))->json('feed'));
    expect($feed->pluck('text')->all())->toBe(['created this task', 'renamed this to “TB History task v2”', 'assigned this to '.$rep->name, 'set the due date to Mar 4', 'moved this to In progress', 'On it'])
        ->and($feed->last()['type'])->toBe('comment')
        ->and($feed->first()['author'])->toBe('You');
});
