<?php

use Illuminate\Support\Facades\DB;
use Webkul\User\Models\User;
use Webkul\Workspace\Platform\Appearance;

afterEach(fn () => DB::table('core_config')->where('code', Appearance::CODE)->delete());

it('lets an admin set the palette for the whole workspace', function () {
    $this->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.appearance'), ['palette' => 'sage'])->assertOk();
    expect(Appearance::palette())->toBe('sage');
    $this->get(route('admin.workspace.tasks.index'))->assertOk()->assertSee('data-workspace-palette="sage"', false)->assertSee('data-palette-locked="0"', false);
    $this->postJson(route('admin.workspace.appearance'), ['palette' => 'neon'])->assertStatus(422);
});

it('keeps everyone else on the admin\'s palette', function () {
    DB::table('core_config')->insert(['code' => Appearance::CODE, 'value' => 'ocean', 'created_at' => now(), 'updated_at' => now()]);
    $roleId = DB::table('roles')->insertGetId(['name' => 'Pest palette viewer', 'description' => 'x', 'permission_type' => 'custom', 'permissions' => json_encode(['dashboard', 'activities']), 'created_at' => now(), 'updated_at' => now()]);
    $user = User::query()->create(['name' => 'Pest Member', 'email' => uniqid('m-').'@palette.test', 'password' => bcrypt('x'), 'role_id' => $roleId, 'status' => 1, 'view_permission' => 'individual']);
    try {
        $r = $this->actingAs($user, 'user')->postJson(route('admin.workspace.appearance'), ['palette' => 'mono']);
        expect(in_array($r->status(), [401, 403], true))->toBeTrue();
        expect(Appearance::palette())->toBe('ocean');
        $this->get(route('admin.dashboard.index'))->assertOk()->assertSee('data-workspace-palette="ocean"', false)->assertSee('data-palette-locked="1"', false);
    } finally {
        $user->delete();
        DB::table('roles')->where('id', $roleId)->delete();
    }
});
