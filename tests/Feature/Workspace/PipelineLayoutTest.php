<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Platform\InboundBoard;
use Webkul\Workspace\Platform\SyncHealth;

uses(DatabaseTransactions::class);

function plDeal(int $pipeline, int $stage, string $title, $created): int
{
    return DB::table('leads')->insertGetId(['title' => $title, 'lead_pipeline_id' => $pipeline, 'lead_pipeline_stage_id' => $stage, 'user_id' => getDefaultAdmin()->id,
        'lead_value' => 0, 'status' => 1, 'created_at' => $created, 'updated_at' => $created]);
}

it('puts the newest cards at the top of each stage', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $main = InboundBoard::main();
    $stage = InboundBoard::firstStage($main->id);
    plDeal($main->id, $stage->id, 'PL Older deal', now()->addDays(5));
    plDeal($main->id, $stage->id, 'PL Newer deal', now()->addDays(6));
    $moved = plDeal($main->id, $stage->id, 'PL Moved in deal', now()->subYears(2));
    DB::table('workspace_stage_history')->insert(['lead_id' => $moved, 'previous_stage_id' => null, 'new_stage_id' => $stage->id, 'actor' => 'test', 'entered_at' => now()->addDays(7)]);
    $html = $this->get(route('admin.workspace.opportunities.index', ['pipeline' => $main->id]))->assertOk()->getContent();
    expect(strpos($html, 'PL Moved in deal'))->toBeLessThan(strpos($html, 'PL Newer deal'))
        ->and(strpos($html, 'PL Newer deal'))->toBeLessThan(strpos($html, 'PL Older deal'));
});

it('opens the Inbound board, with only its own stages, when Inbound is picked in the channel filter', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $board = InboundBoard::install();
    $main = InboundBoard::main();
    $this->get(route('admin.workspace.opportunities.index', ['pipeline' => $main->id, 'channel' => 'inbound']))
        ->assertRedirect(route('admin.workspace.opportunities.index', ['pipeline' => $board->id]));
    $html = $this->get(route('admin.workspace.opportunities.index', ['pipeline' => $board->id]))->assertOk()->getContent();
    preg_match_all('/class="ws-stage-label[^"]*">([^<]+)</', $html, $m);
    expect($m[1])->toBe(['New inbound lead', 'Contact attempted', 'Contacted', 'Discovery call booked', 'Won', 'Closed']);
});

it('folds empty and closed stages by default without hiding any deal', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $board = InboundBoard::install();
    $first = InboundBoard::firstStage($board->id);
    plDeal($board->id, $first->id, 'PL Inbound card', now());
    $html = $this->get(route('admin.workspace.opportunities.index', ['pipeline' => $board->id]))->assertOk()->getContent();
    expect($html)->toContain('data-stage="'.$first->id.'"')->toContain('PL Inbound card')->toContain('Compact cards')->toContain('Show all stages');
    expect(substr_count($html, 'class="ws-col is-collapsed"'))->toBeGreaterThanOrEqual(2); // Won and Closed at least
    expect($html)->not->toMatch('/class="ws-col is-collapsed"[^>]*data-stage="'.$first->id.'"/');
});

it('shows every sync with its state, last success and error, and calls nothing', function () {
    Http::preventStrayRequests();
    $this->actingAs(getDefaultAdmin(), 'user');
    DB::table('workspace_connections')->insert(['kind' => 'mailbox', 'provider' => 'google', 'user_id' => getDefaultAdmin()->id, 'address' => 'pl-'.uniqid().'@example.test', 'status' => 'error',
        'credentials' => encrypt(json_encode([])), 'data' => json_encode(['last_error' => 'Token refresh failed']), 'synced_at' => now()->subHours(3), 'created_at' => now(), 'updated_at' => now()]);
    Cache::put(SyncHealth::BEAT, now()->toIso8601String(), 60);
    $rows = collect(app(SyncHealth::class)->rows());
    expect($rows->firstWhere('name', 'Background scheduler')['state'])->toBe('up');
    expect($rows->first(fn ($r) => str_starts_with($r['name'], 'Gmail') && $r['error'] === 'Token refresh failed')['state'])->toBe('down');
    $this->get(route('admin.workspace.operations.status'))->assertOk()->assertSee('Sync status')->assertSee('Token refresh failed')->assertSee('Background scheduler');
    Cache::forget(SyncHealth::BEAT);
    expect(collect(app(SyncHealth::class)->rows())->firstWhere('name', 'Background scheduler')['state'])->toBe('warn');
});

it('links every pipeline from Opportunities and keeps the board header to one row', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $main = InboundBoard::main();
    $stage = InboundBoard::firstStage($main->id);
    plDeal($main->id, $stage->id, 'PL Sidebar deal', now());
    $html = $this->get(route('admin.workspace.opportunities.index', ['pipeline' => $main->id]))->assertOk()->getContent();
    // The pipeline picker on the board replaced the sidebar's pipeline list.
    expect($html)->toContain('>Opportunities</span>')
        ->toContain(route('admin.workspace.opportunities.index', ['pipeline' => $main->id]))
        ->toContain('class="ws-pipe-totals"')
        ->toContain('class="sr-only"')
        ->not->toContain('class="ws-summary"');
});
