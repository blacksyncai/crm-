<?php

use Webkul\Workspace\Services\ClerkAuth;

function landingConfig($response): array
{
    return json_decode(str($response->getContent())->between('id="bs-landing-config">', '</script>')->toString(), true);
}

it('shows the public website at the root with Clerk sign-up and sign-in links', function () {
    test()->mock(ClerkAuth::class)->shouldReceive('configured')->andReturn(true);

    $response = test()->get('/')->assertOk()
        ->assertSee('id="bs-landing"', false)
        ->assertSee('branding/blacksync-icon.svg', false);
    $config = landingConfig($response);

    expect(route('krayin.home'))->toBe(url('/'))
        ->and($config['signUpUrl'])->toBe(route('admin.workspace.clerk.login', ['signup' => 1]))
        ->and($config['signInUrl'])->toBe(route('admin.workspace.clerk.login'))
        ->and($config['appUrl'])->toBeNull()
        ->and($config['mcpUrl'])->toBe(url('/mcp'));
});

it('falls back to the classic login and offers signed-in people their CRM', function () {
    test()->mock(ClerkAuth::class)->shouldReceive('configured')->andReturn(false);

    $guest = landingConfig(test()->get('/')->assertOk());
    $member = landingConfig(test()->actingAs(getDefaultAdmin(), 'user')->get('/')->assertOk());

    expect($guest['signUpUrl'])->toBe(route('admin.session.create'))
        ->and($guest['signInUrl'])->toBe(route('admin.session.create'))
        ->and($member['appUrl'])->toBe(route('admin.workspace.inbox.index'));
});
