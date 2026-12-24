<?php

use Webkul\Workspace\Services\CallRecords;
use Webkul\Workspace\Services\Presenter;

it('turns provider errors into plain words and drops unknown call details', function () {
    expect(CallRecords::readableSummary('Call failed (503 Service Unavailable).'))->toBe('The call did not go through: the calling service was briefly unavailable.')
        ->and(CallRecords::readableSummary('Jane booked a demo.'))->toBe('Jane booked a demo.')
        ->and(CallRecords::readableSummary(''))->toBeNull()
        ->and(CallRecords::meaningful([['Interest level', 'unknown'], ['Budget', '$500'], ['Outcome', 'do_not_call']]))->toBe([['Budget', '$500'], ['Outcome', 'Do not call']]);
});

it('shows activity text without machine headers, raw codes or links', function () {
    $activity = (object) ['comment' => "BlackSync AI call: Left voicemail\nAgent: Business Brokers · Zone V2 · Duration 0:08\nThe call ended with no live conversation. The contact did not speak, and the agent's action was recorded as 'hung_up'.\nAgreed next step: none agreed\nCall details and recording: https://blacksync.ai/calls/abc", 'additional' => null];
    $body = Presenter::activityBody($activity);
    expect($body['text'])->toBe('The call ended with no live conversation. The contact did not speak.');
    expect($body['text'])->not->toContain('hung_up')->not->toContain('https://')->not->toContain('Agent:')->not->toContain('Zone V2');
    expect($body['link'])->toBe('https://blacksync.ai/calls/abc')->and($body['next'])->toBeNull();
});

it('gives legacy admin pages the language tag their price formatting reads', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.leads.index'))
        ->assertOk()
        ->assertSee('http-equiv="content-language"', false)
        ->assertSee('name="currency"', false);
});
