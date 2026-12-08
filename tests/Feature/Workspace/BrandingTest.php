<?php

it('uses BlackSync branding on sign-in and password recovery', function () {
    foreach (['admin.session.create', 'admin.forgot_password.create'] as $route) {
        test()->get(route($route))->assertOk()
            ->assertSee('BlackSync')
            ->assertSee('branding/blacksync-logo.svg', false)
            ->assertSee('branding/blacksync-icon.svg', false)
            ->assertDontSee('Powered by Krayin')
            ->assertDontSee('images/logo.svg');
    }
});

it('uses BlackSync branding in the workspace and advanced CRM', function () {
    foreach (['admin.workspace.inbox.index', 'admin.dashboard.index'] as $route) {
        test()->actingAs(getDefaultAdmin(), 'user')->get(route($route))
            ->assertOk()->assertSee('BlackSync')
            ->assertSee('branding/blacksync-icon.svg', false)
            ->assertDontSee('images/logo.svg');
    }
});
