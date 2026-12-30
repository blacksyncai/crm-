<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

uses(DatabaseTransactions::class);

function navAdmin(): User
{
    $role = Role::create(['name' => 'nav-'.uniqid(), 'description' => 'test', 'permission_type' => 'all', 'permissions' => null]);

    return User::create(['name' => 'Nav '.uniqid(), 'email' => uniqid('nav-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);
}

it('shows one navigation, with leads, the pipeline and opportunities as views of Opportunities', function () {
    $this->actingAs(navAdmin(), 'user');

    foreach (['admin.workspace.leads.index', 'admin.workspace.opportunities.index', 'admin.workspace.opportunities.list'] as $route) {
        $html = $this->get(route($route))->assertOk()->getContent();

        // No second, top-bar navigation.
        expect($html)->not->toContain('cw-primary')
            ->and(substr_count($html, 'class="cw-dock"'))->toBe(1)
            ->and($html)->toContain('aria-label="Lead views"')
            // The sidebar marks Opportunities as the current page on all three views.
            ->and($html)->toMatch('#<nav class="cw-dock".*?<a [^>]*aria-current="page"[^>]*>(?:(?!</a>).)*<span\s+data-short="Deals"\s*>Opportunities</span></a>#s');
    }

    $board = $this->get(route('admin.workspace.opportunities.index'))->getContent();
    expect($board)->toContain('Manage pipeline')->toContain('Upload leads CSV')->not->toContain('Manage pipelines');
});
