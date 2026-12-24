<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Webkul\Workspace\Jobs\SyncCalendar;
use Webkul\Workspace\Platform\GoogleCalendar;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Repositories\ConnectionRepository;

uses(DatabaseTransactions::class);
beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
});

function editingCalendar(): array
{
    $account = app(ConnectionRepository::class)->create(['kind' => 'calendar', 'provider' => 'google', 'user_id' => getDefaultAdmin()->id, 'address' => 'calendar@example.test', 'credentials' => ['access_token' => 'test-only', 'expires_at' => time() + 3600], 'data' => ['calendars' => [['id' => 'primary', 'accessRole' => 'owner']]], 'status' => 'connected']);
    $event = ['id' => 'eventid', 'etag' => '"v1"', 'summary' => 'Discovery', 'start' => ['dateTime' => now()->addDay()->setTime(10, 0)->toRfc3339String()], 'end' => ['dateTime' => now()->addDay()->setTime(11, 0)->toRfc3339String()], 'calendar_id' => 'primary'];
    $key = hash('sha256', 'primary|eventid');
    app(NativeClient::class)->store($account, 'calendar_event', $key, $event);

    return [$account, $event, ['event_key' => $key, 'etag' => '"v1"', 'summary' => 'Updated discovery', 'start' => now()->addDay()->setTime(12, 0)->format('Y-m-d H:i'), 'end' => now()->addDay()->setTime(13, 0)->format('Y-m-d H:i'), 'timezone' => 'UTC', 'confirmed' => 1]];
}

it('updates a meeting with an etag while preserving fields outside the patch', function () {
    [$account,$event,$payload] = editingCalendar();
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.calendar.index'))->assertOk()->assertSee('Edit meeting');
    Http::fake(function ($r) use ($event) {
        if ($r->method() === 'PATCH') {
            expect($r->header('If-Match')[0])->toBe('"v1"');
            expect($r->data())->not->toHaveKeys(['attendees', 'description', 'conferenceData']);

            return Http::response(array_merge($event, $r->data(), ['etag' => '"v2"']));
        }

        return Http::response(str_contains($r->url(), '/events?') ? ['items' => [$event]] : $event);
    });
    test()->actingAs(getDefaultAdmin(), 'user')->post(route('admin.workspace.calendar.update', $account->id), $payload)->assertSessionHasNoErrors()->assertRedirect();
    Http::assertSent(fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), 'sendUpdates=all'));
    expect(app(NativeClient::class)->records($account, 'calendar_event')->first()->data['summary'])->toBe('Updated discovery');
});

it('rejects a stale meeting without making a provider mutation', function () {
    [$account,$event,$payload] = editingCalendar();
    Http::fake(['https://www.googleapis.com/calendar/v3/calendars/primary/events/eventid' => Http::response(array_merge($event, ['etag' => '"v2"']))]);
    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.calendar.update', $account->id), $payload)->assertConflict();
    Http::assertSentCount(1);
    Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
});

it('detects an overlapping event instead of treating the edited event as its own conflict', function () {
    [$account,$event] = editingCalendar();
    Http::fake(['https://www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response(['items' => [$event, array_merge($event, ['id' => 'other-event'])]])]);
    expect(app(GoogleCalendar::class)->freeExcept($account, 'primary', now()->addDay(), now()->addDay()->addHour(), 'eventid'))->toBeFalse();
});

it('does not poll a webhook-only inbound provider or resolve its processor', function () {
    config(['mail-receiver.default' => 'sendgrid']);
    test()->artisan('inbound-emails:process')->expectsOutputToContain('no mailbox polling')->assertSuccessful();
    Http::assertNothingSent();
});

it('shows synced meetings with a readable local time and never raw template code', function () {
    [$account] = editingCalendar();
    app(NativeClient::class)->store($account, 'calendar_event', 'k2', ['id' => 'e2', 'summary' => 'BlackSync | Maxwell Jones', 'start' => ['dateTime' => now()->addDays(2)->setTime(15, 30)->toRfc3339String()], 'end' => ['dateTime' => now()->addDays(2)->setTime(16, 0)->toRfc3339String()], 'attendees' => [['email' => 'max@example.test', 'displayName' => 'Maxwell Jones']], 'hangoutLink' => 'https://meet.google.com/abc-defg-hij']);
    $html = test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.calendar.index'))->assertOk()
        ->assertSee('BlackSync | Maxwell Jones')->assertSee('3:30 PM')->assertSee('30 min')->assertSee('Maxwell Jones')->assertSee('Join')
        ->assertSee('Edit time or title')->assertDontSee('Connect Google Calendar')->getContent();
    expect($html)->not->toContain('@__raw_block')->not->toContain('{{ $')->not->toContain('@php')->not->toContain('Last successful sync');
});

it('re-syncs a calendar whose last sync time is in the future instead of waiting for it', function () {
    [$account] = editingCalendar();
    $account->forceFill(['synced_at' => now()->addHours(5)->addMinutes(30)])->save();
    test()->artisan('workspace:platform-sync')->assertSuccessful();
    Queue::assertPushed(SyncCalendar::class);

    Queue::fake();
    $account->forceFill(['synced_at' => now()->subMinute()])->save();
    test()->artisan('workspace:platform-sync')->assertSuccessful();
    Queue::assertNotPushed(SyncCalendar::class);
});
