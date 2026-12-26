<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Http\Controllers\CalendarAppsController;
use Webkul\Workspace\Models\Connection;

uses(DatabaseTransactions::class);

function calendlyEvent(string $uuid, string $status = 'active'): array
{
    return ['uri' => 'https://api.calendly.com/scheduled_events/'.$uuid, 'name' => 'Intro call', 'status' => $status,
        'start_time' => now()->addDays(2)->setTime(16, 0)->toIso8601ZuluString(), 'end_time' => now()->addDays(2)->setTime(16, 30)->toIso8601ZuluString(),
        'location' => ['join_url' => 'https://zoom.example/j/1']];
}

it('connects Calendly with a token and brings bookings in as leads and meetings', function () {
    $uuid = 'EV'.uniqid();
    Http::fake([
        'api.calendly.com/users/me' => Http::response(['resource' => ['uri' => 'https://api.calendly.com/users/U1', 'email' => 'owner@example.com', 'name' => 'Owner', 'scheduling_url' => 'https://calendly.com/owner']]),
        'api.calendly.com/scheduled_events/*/invitees*' => Http::response(['collection' => [['name' => 'Casey Fixture', 'email' => 'casey.calendly@example.com', 'status' => 'active',
            'questions_and_answers' => [['question' => 'Company name', 'answer' => 'Casey Homes']]]]]),
        'api.calendly.com/scheduled_events?*' => Http::sequence()->push(['collection' => [calendlyEvent($uuid)]])->push(['collection' => [calendlyEvent($uuid, 'canceled')]]),
    ]);
    $admin = getDefaultAdmin();
    $this->actingAs($admin, 'user');

    $this->get(route('admin.workspace.calendar_apps.index'))->assertOk()->assertSee('Open Calendly')->assertSee('Generate new token');
    $this->post(route('admin.workspace.calendly.connect'), ['token' => str_repeat('t', 40)])->assertRedirect()->assertSessionHas('success');

    $connection = CalendarAppsController::calendly($admin->id);
    expect($connection->data['user_uri'])->toBe('https://api.calendly.com/users/U1')
        ->and(DB::table('workspace_connections')->where('id', $connection->id)->value('credentials'))->not->toContain(str_repeat('t', 40));
    $person = DB::table('persons')->where('emails', 'like', '%casey.calendly@example.com%')->first();
    expect($person)->not->toBeNull()
        ->and(DB::table('organizations')->where('id', $person->organization_id)->value('name'))->toBe('Casey Homes');
    $meetingId = DB::table('workspace_task_triggers')->where('trigger_key', 'cal:'.$connection->id.':'.$uuid)->value('activity_id');
    expect(DB::table('activities')->where('id', $meetingId)->value('type'))->toBe('meeting');

    // Cancelled in Calendly: the meeting is closed.
    $this->post(route('admin.workspace.calendly.sync'))->assertSessionHas('success');
    expect(DB::table('activities')->where('id', $meetingId)->value('is_done'))->toBe(1);

    $this->delete(route('admin.workspace.calendly.disconnect'))->assertSessionHas('success');
    expect(CalendarAppsController::live($connection->fresh()))->toBeFalse();
});

it('rejects a bad Calendly token without saving anything', function () {
    Http::fake(['api.calendly.com/users/me' => Http::response(['title' => 'Unauthenticated'], 401)]);
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->post(route('admin.workspace.calendly.connect'), ['token' => str_repeat('x', 40)])->assertSessionHasErrors('calendly');
    expect(CalendarAppsController::calendly(getDefaultAdmin()->id))->toBeNull();
});

it('books a lead on Cal.com from the CRM and offers a filled-in Calendly link', function () {
    $admin = getDefaultAdmin();
    Connection::where('kind', 'ingestion')->whereIn('provider', ['cal_com', 'calendly'])->where('user_id', $admin->id)->delete();
    Connection::create(['user_id' => $admin->id, 'kind' => 'ingestion', 'provider' => 'cal_com', 'address' => (string) Str::uuid(), 'status' => 'connected',
        'credentials' => ['api_key' => 'cal_live_k'], 'data' => ['mode' => 'api', 'enabled' => true, 'username' => 'owner', 'account_email' => 'owner@example.com']]);
    Connection::create(['user_id' => $admin->id, 'kind' => 'ingestion', 'provider' => 'calendly', 'address' => (string) Str::uuid(), 'status' => 'connected',
        'credentials' => ['token' => 'tok'], 'data' => ['mode' => 'api', 'enabled' => true, 'user_uri' => 'https://api.calendly.com/users/U1', 'scheduling_url' => 'https://calendly.com/owner']]);
    $company = Organization::create(['name' => 'Book Co '.uniqid(), 'user_id' => $admin->id]);
    $person = Person::create(['name' => 'Bea Booker', 'organization_id' => $company->id, 'user_id' => $admin->id, 'emails' => [['value' => 'bea.book@example.com', 'label' => 'work']], 'contact_numbers' => []]);
    $slot = now()->addDays(1)->setTime(15, 0)->utc()->toIso8601ZuluString();
    Http::fake([
        'api.cal.com/v2/event-types*' => Http::response(['status' => 'success', 'data' => [['id' => 77, 'title' => 'Discovery', 'slug' => 'discovery', 'lengthInMinutes' => 30]]]),
        'api.cal.com/v2/slots*' => Http::response(['status' => 'success', 'data' => [now()->addDays(1)->toDateString() => [['start' => $slot]]]]),
        'api.cal.com/v2/bookings' => Http::response(['status' => 'success', 'data' => ['uid' => 'bk_new']], 201),
        'api.cal.com/v2/bookings?*' => Http::response(['status' => 'success', 'data' => []]),
        'api.calendly.com/event_types*' => Http::response(['collection' => [['uri' => 'https://api.calendly.com/event_types/E1', 'name' => 'Intro', 'duration' => 15, 'scheduling_url' => 'https://calendly.com/owner/intro']]]),
    ]);
    $this->actingAs($admin, 'user');

    $this->get(route('admin.workspace.leads.view', $company->id))->assertOk()->assertSee('Book a meeting');
    $options = $this->getJson(route('admin.workspace.booking.options', $company->id))->assertOk()->json();
    expect(collect($options['apps'])->pluck('key')->all())->toBe(['cal_com', 'calendly'])
        ->and($options['apps'][0]['types'][0]['id'])->toBe('77')
        ->and($options['apps'][1]['types'][0]['url'])->toBe('https://calendly.com/owner/intro')
        ->and($options['guests'][0]['email'])->toBe('bea.book@example.com');

    $this->getJson(route('admin.workspace.booking.slots', ['event_type' => '77', 'timezone' => 'America/Detroit']))->assertOk()->assertJsonPath('days.'.now()->addDays(1)->toDateString().'.0', $slot);
    $this->postJson(route('admin.workspace.booking.book', $company->id), ['event_type' => '77', 'start' => $slot, 'person_id' => $person->id, 'timezone' => 'America/Detroit'])
        ->assertOk()->assertJsonPath('uid', 'bk_new');
    Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.cal.com/v2/bookings'
        && $r['eventTypeId'] === 77 && $r['attendee']['email'] === 'bea.book@example.com' && $r['attendee']['timeZone'] === 'America/Detroit');
});

it('shows real app logos on the integrations page', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.hub.index'))->assertOk()->assertSee('Calendly')->assertSee('Cal.com')->assertSee('Google Calendar')->assertSee('ws-app-logo', false)->assertSee('--logo: #006BFF', false);
});

it('puts Email, Calls, Texts and Missed across the top of the inbox and the calls feed', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->get(route('admin.workspace.inbox.index'))->assertOk()->assertSee('ws-comms-switch', false)->assertSeeInOrder(['Email', 'Calls', 'Texts', 'Missed']);
    $this->get(route('admin.workspace.conversations.index', ['channel' => 'texts']))->assertOk()->assertSee('ws-comms-tab is-texts is-active', false);
});
