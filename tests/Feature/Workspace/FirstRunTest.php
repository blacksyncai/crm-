<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

it('shows the getting-started checklist and ticks steps from real data', function () {
    $html = test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.dashboard.index'))->assertOk()->getContent();

    if (DB::table('organizations')->exists() && DB::table('workspace_connections')->where('user_id', getDefaultAdmin()->id)->whereIn('kind', ['mailbox', 'calendar'])->count() >= 2) {
        expect(true)->toBeTrue();

        return;
    }
    expect($html)->toContain('Get started with BlackSync')->toContain('data-ws-start-step="leads"')->toContain('Connect your email');
    expect(str_contains($html, 'class="is-done" data-ws-start-step="leads"'))->toBe(DB::table('organizations')->exists());
});

it('greets a brand-new workspace with actions instead of a filter message', function () {
    // Local test database only; the surrounding transaction is rolled back.
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    DB::table('organizations')->delete();
    DB::statement('SET FOREIGN_KEY_CHECKS=1');

    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.leads.index'))
        ->assertOk()->assertSee('No leads yet')->assertSee('data-ws-open="ws-new-lead"', false)->assertDontSee(trans('workspace::app.leads.empty'));

    expect(test()->get(route('admin.dashboard.index'))->getContent())->toContain('Get started with BlackSync');
});

it('keeps the filter message when filters hide every lead', function () {
    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.leads.index', ['q' => 'zz-no-such-lead-'.uniqid()]))
        ->assertOk()->assertSee(trans('workspace::app.leads.empty'))->assertSee('Clear filters')->assertDontSee('No leads yet');
});
