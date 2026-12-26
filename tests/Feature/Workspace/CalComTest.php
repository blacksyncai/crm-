<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Http\Controllers\CalComController;

uses(DatabaseTransactions::class);

function calBooking(array $overrides = []): array
{
    return array_merge(['uid' => 'bk_'.uniqid(), 'title' => 'Discovery Call between BlackSync and Dana Fixture', 'status' => 'accepted',
        'start' => now()->addDays(2)->setTime(15, 0)->toIso8601String(), 'end' => now()->addDays(2)->setTime(15, 30)->toIso8601String(),
        'meetingUrl' => 'https://meet.example/abc', 'attendees' => [['name' => 'Dana Fixture', 'email' => 'dana.calfixture@example.com']],
        'bookingFieldsResponses' => ['company' => 'Fixture Realty']], $overrides);
}

it('connects Cal.com with a key and brings bookings in as leads, meetings and discovery deals', function () {
    $stage = DB::table('lead_pipeline_stages')->first();
    $booking = calBooking();
    Http::fake([
        'api.cal.com/v2/me' => Http::response(['status' => 'success', 'data' => ['email' => 'owner@example.com', 'username' => 'owner']]),
        'api.cal.com/v2/bookings*' => Http::sequence()->push(['status' => 'success', 'data' => [$booking]])
            ->push(['status' => 'success', 'data' => [$booking]])
            ->push(['status' => 'success', 'data' => [array_merge($booking, ['start' => now()->addDays(3)->toIso8601String(), 'end' => now()->addDays(3)->addMinutes(30)->toIso8601String()])]])
            ->push(['status' => 'success', 'data' => [array_merge($booking, ['status' => 'cancelled', 'start' => now()->addDays(3)->toIso8601String(), 'end' => now()->addDays(3)->addMinutes(30)->toIso8601String()])]]),
    ]);
    $admin = getDefaultAdmin();
    $this->actingAs($admin, 'user');

    $this->get(route('admin.workspace.calendar_apps.index'))->assertOk()->assertSee('Open Cal.com');
    $this->post(route('admin.workspace.calcom.connect'), ['api_key' => 'cal_live_testkey123', 'stage_id' => $stage->id])->assertRedirect()->assertSessionHas('success');

    $connection = CalComController::mine($admin->id);
    expect($connection->credentials['api_key'])->toBe('cal_live_testkey123')
        ->and(DB::table('workspace_connections')->where('id', $connection->id)->value('credentials'))->not->toContain('cal_live_testkey123');
    $person = DB::table('persons')->where('emails', 'like', '%dana.calfixture@example.com%')->first();
    expect($person)->not->toBeNull();
    $meetingId = DB::table('workspace_task_triggers')->where('trigger_key', 'cal:'.$connection->id.':'.$booking['uid'])->value('activity_id');
    $meeting = DB::table('activities')->find($meetingId);
    expect($meeting->type)->toBe('meeting')->and($meeting->is_done)->toBe(0)
        ->and(DB::table('leads')->where('person_id', $person->id)->value('lead_pipeline_stage_id'))->toBe($stage->id);

    // Same booking again: nothing new. Rescheduled: the meeting moves. Cancelled: it's closed.
    $this->post(route('admin.workspace.calcom.sync'))->assertSessionHas('success', 'Up to date: no new bookings.');
    $this->post(route('admin.workspace.calcom.sync'))->assertSessionHas('success');
    expect(substr(DB::table('activities')->where('id', $meetingId)->value('schedule_from'), 0, 10))->toBe(now()->addDays(3)->toDateString());
    $this->post(route('admin.workspace.calcom.sync'));
    expect(DB::table('activities')->where('id', $meetingId)->value('is_done'))->toBe(1)
        ->and(DB::table('workspace_task_triggers')->where('trigger_key', 'like', 'cal:'.$connection->id.':%')->count())->toBe(1);
});

it('rejects a bad Cal.com key without saving anything', function () {
    Http::fake(['api.cal.com/v2/me' => Http::response(['status' => 'error'], 401)]);
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->post(route('admin.workspace.calcom.connect'), ['api_key' => 'cal_live_wrongkey'])->assertSessionHasErrors('api_key');
    expect(CalComController::mine(getDefaultAdmin()->id))->toBeNull();
});
