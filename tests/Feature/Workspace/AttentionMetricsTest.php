<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Organization;
use Webkul\Workspace\Platform\AttentionMetrics;
use Webkul\Workspace\Platform\AttributionService;

uses(DatabaseTransactions::class);
it('builds scoped attention counts and a truthful personal agenda from records', function () {
    $user = getDefaultAdmin();
    $own = Organization::create(['name' => uniqid('Attention own '), 'user_id' => $user->id]);
    $outside = Organization::create(['name' => uniqid('Attention other '), 'user_id' => null]);
    foreach ([$own, $outside] as $company) {
        app(AttributionService::class)->touch($company->id, 'website', 'attention:'.$company->id, 'form.submitted');
    }
    $before = app(AttentionMetrics::class)->data($user, [$user->id]);
    Activity::create(['type' => 'lunch', 'title' => 'Overdue attention test', 'user_id' => $user->id, 'schedule_from' => now()->subDays(2), 'is_done' => 0]);
    Activity::create(['type' => 'meeting', 'title' => 'Today attention test', 'user_id' => $user->id, 'schedule_from' => now()->setTime(15, 30), 'is_done' => 0]);
    $result = app(AttentionMetrics::class)->data($user, [$user->id]);
    $items = collect($result['items'])->keyBy('label');
    expect($items['Overdue follow-ups']['count'])->toBe($before['items'][0]['count'] + 1);
    expect($items['Due today']['count'])->toBe($before['items'][1]['count'] + 1);
    expect($items['New website prospects']['count'])->toBe(1);
    expect(collect($result['agenda'])->pluck('title'))->toContain('Today attention test')->not->toContain('Overdue attention test');
    expect($result['timezone'])->toBe(config('app.timezone'));
});
