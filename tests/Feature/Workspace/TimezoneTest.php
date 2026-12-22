<?php

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Platform\Timezones;

afterEach(function () {
    DB::table('workspace_user_preferences')->where('user_id', getDefaultAdmin()->id)->delete();
});

it('saves the zone the browser reports, once, and keeps a choice made on purpose', function () {
    $admin = getDefaultAdmin();
    // Start clean: a browser session on this database may already have saved this person's zone.
    DB::table('workspace_user_preferences')->where('user_id', $admin->id)->delete();
    test()->withoutMiddleware(ThrottleRequests::class);
    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.preferences.timezone'), ['timezone' => 'America/Chicago'])->assertOk()->assertJsonPath('saved', true);
    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.preferences.timezone'), ['timezone' => 'Europe/Paris'])->assertOk()->assertJsonPath('saved', false);
    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.preferences.timezone'), ['timezone' => 'America/Denver', 'manual' => true])->assertOk()->assertJsonPath('saved', true);
    test()->actingAs($admin, 'user')->postJson(route('admin.workspace.preferences.timezone'), ['timezone' => 'Mars/Base'])->assertStatus(422);

    expect(app(Timezones::class)->zoneFor($admin->id))->toBe('America/Denver');
});

it('falls back to the workspace default zone', function () {
    config(['workspace.timezone.default' => 'America/Los_Angeles']);
    expect(app(Timezones::class)->zoneFor(null))->toBe('America/Los_Angeles');
    config(['workspace.timezone.default' => 'Nowhere/Else']);
    expect(app(Timezones::class)->zoneFor(null))->toBe(Timezones::DEFAULT_ZONE);
});

it('only shifts zones with one fixed offset', function () {
    expect(app(Timezones::class)->offsetMinutes('Asia/Kolkata'))->toBe(330)
        ->and(fn () => app(Timezones::class)->offsetMinutes('America/New_York'))->toThrow(RuntimeException::class);
});

it('keeps per-person zones off until the database is on UTC', function () {
    config(['workspace.timezone.per_user' => true]);
    expect(app(Timezones::class)->migrated())->toBeFalse()
        ->and(app(Timezones::class)->perUserActive())->toBeFalse();
});

it('refuses to migrate while the app still writes in the old zone', function () {
    config(['app.timezone' => 'Asia/Kolkata']);
    expect(fn () => app(Timezones::class)->migrate('Asia/Kolkata', 'nope_tzbak'))->toThrow(RuntimeException::class, 'APP_TIMEZONE=UTC');
});

it('plans without changing anything', function () {
    $before = DB::table('activities')->max('updated_at');
    $plan = app(Timezones::class)->plan('Asia/Kolkata');

    expect($plan['shift_minutes'])->toBe(-330)
        ->and($plan['tables'])->toHaveKey('activities')
        ->and(DB::table('activities')->max('updated_at'))->toBe($before);
});
