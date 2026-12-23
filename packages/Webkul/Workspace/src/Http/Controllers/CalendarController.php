<?php

namespace Webkul\Workspace\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Workspace\Jobs\SyncCalendar;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\GoogleCalendar;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Repositories\ConnectionRepository;

class CalendarController extends Controller
{
    protected function own(int $id)
    {
        return app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'calendar')->where('user_id', $this->currentUser()->id)->findOrFail($id);
    }

    public function index(ConnectionRepository $connections, NativeClient $store)
    {
        $accounts = $connections->getModel()->newQuery()->where('kind', 'calendar')->where('user_id', $this->currentUser()->id)->get();
        $events = collect();
        foreach ($accounts as $account) {
            foreach ($store->records($account, 'calendar_event') as $row) {
                $event = $row->data;
                if (($event['status'] ?? '') !== 'cancelled') {
                    $events->push(['connection' => $account, 'event' => $event, 'key' => $row->external_id]);
                }
            }
        }

        return view('workspace::operations.calendar', ['accounts' => $accounts, 'events' => $events->sortBy(fn ($row) => $row['event']['start']['dateTime'] ?? $row['event']['start']['date'] ?? '')->values(), 'organizations' => $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery())->orderBy('name')->get(['id', 'name'])]);
    }

    public function connect()
    {
        return redirect()->route('admin.workspace.mailboxes.connect', ['google', 'calendar' => 1]);
    }

    public function sync(int $id)
    {
        $a = $this->own($id);
        SyncCalendar::dispatch($a->id)->afterCommit();

        return back()->with('success', 'Calendar sync queued.');
    }

    public function select(int $id)
    {
        $a = $this->own($id);
        $data = request()->validate(['calendar_ids' => 'required|array|min:1|max:8', 'calendar_ids.*' => 'required|string|max:255']);
        $allowed = array_column($a->data['calendars'] ?? [], 'id');
        abort_unless(collect($data['calendar_ids'])->every(fn ($v) => in_array($v, $allowed, true)), 403);
        $a->data = array_merge($a->data ?? [], ['selected_calendar_ids' => $data['calendar_ids'], 'calendars_chosen' => true]);
        $a->save();
        SyncCalendar::dispatch($a->id)->afterCommit();

        return back()->with('success', 'Calendars selected.');
    }

    public function availability(int $id, GoogleCalendar $calendar)
    {
        $a = $this->own($id);
        $data = $this->validated(false);
        $this->allowedCalendar($a, $data['calendar_id']);
        $from = Carbon::parse($data['start'], $data['timezone']);
        $to = Carbon::parse($data['end'], $data['timezone']);
        $free = $calendar->free($a, $data['calendar_id'], $from, $to);

        return response()->json(['available' => $free, 'user_time' => $from->toRfc3339String(), 'prospect_time' => $from->copy()->setTimezone($data['prospect_timezone'] ?? $data['timezone'])->toRfc3339String(), 'message' => $free ? 'Available at the time checked. Availability is rechecked before booking.' : 'This calendar already has a conflicting event.']);
    }

    protected function validated(bool $create): array
    {
        $rules = ['calendar_id' => 'required|string|max:255', 'start' => 'required|date', 'end' => 'required|date|after:start', 'timezone' => 'required|timezone', 'prospect_timezone' => 'nullable|timezone'];
        if ($create) {
            $rules += ['request_id' => 'required|uuid', 'summary' => 'required|string|max:255', 'description' => 'nullable|string|max:10000', 'attendees' => 'nullable|string|max:2000', 'organization_id' => 'nullable|integer|exists:organizations,id', 'confirmed' => 'accepted'];
        }

        return request()->validate($rules);
    }

    protected function allowedCalendar($account, string $id): void
    {
        $cal = collect($account->data['calendars'] ?? [])->firstWhere('id', $id);
        abort_unless($cal && in_array($cal['accessRole'] ?? '', ['owner', 'writer']), 403, 'Choose an authorized writable calendar.');
    }

    public function create(int $id, GoogleCalendar $calendar)
    {
        $a = $this->own($id);
        $data = $this->validated(true);
        $this->allowedCalendar($a, $data['calendar_id']);
        $from = Carbon::parse($data['start'], $data['timezone']);
        $to = Carbon::parse($data['end'], $data['timezone']);
        abort_if($from->diffInHours($to) > 24, 422, 'Meetings must be at most 24 hours.');
        if (! empty($data['organization_id'])) {
            $org = DB::table('organizations')->find($data['organization_id']);
            $this->ensureOwnerVisible($org->user_id);
        }
        $emails = collect(explode(',', $data['attendees'] ?? ''))->map(fn ($email) => trim($email))->filter()->values();
        abort_unless($emails->every(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL)), 422, 'Enter valid attendee emails separated by commas.');
        $event = DB::transaction(function () use ($a, $data, $from, $to, $emails, $calendar) {
            DB::table('workspace_connections')->where('id', $a->id)->lockForUpdate()->firstOrFail();
            $eventId = hash('sha256', 'crm:'.$a->id.':'.$data['request_id']);
            $existing = $calendar->request($a)->get('https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($data['calendar_id']).'/events/'.$eventId);
            if ($existing->successful()) {
                return $existing->json();
            }abort_unless($existing->status() === 404, 502, 'Calendar idempotency check failed.');
            abort_unless($calendar->free($a, $data['calendar_id'], $from, $to), 409, 'A conflicting meeting already exists. Choose another time.');
            $payload = ['id' => $eventId, 'summary' => $data['summary'], 'description' => $data['description'] ?? '', 'start' => ['dateTime' => $from->toRfc3339String(), 'timeZone' => $data['timezone']], 'end' => ['dateTime' => $to->toRfc3339String(), 'timeZone' => $data['timezone']], 'attendees' => $emails->map(fn ($email) => ['email' => $email])->all(), 'conferenceData' => ['createRequest' => ['requestId' => $eventId]], 'extendedProperties' => ['private' => ['crmOrganizationId' => (string) ($data['organization_id'] ?? '')]]];
            $response = $calendar->request($a)->post('https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($data['calendar_id']).'/events?conferenceDataVersion=1&sendUpdates=all', $payload);
            abort_unless($response->successful(), 502, 'Google did not confirm creation. Check Calendar before retrying.');

            return $response->json();
        });
        $calendar->persist($a, $data['calendar_id'], $event);
        AttributionService::audit('calendar.event_created', 'connection', $a->id, ['event_id' => $event['id']]);

        return back()->with('success', 'Google Calendar confirmed the meeting.');
    }

    public function update(int $id, GoogleCalendar $calendar, NativeClient $store)
    {
        $a = $this->own($id);
        $data = request()->validate(['event_key' => 'required|string|size:64', 'etag' => 'required|string|max:255', 'summary' => 'required|string|max:255', 'start' => 'required|date', 'end' => 'required|date|after:start', 'timezone' => 'required|timezone', 'confirmed' => 'accepted']);
        $row = $store->records($a, 'calendar_event')->firstWhere('external_id', $data['event_key']);
        abort_unless($row, 404);
        $event = $row->data;
        $this->allowedCalendar($a, $event['calendar_id']);
        abort_if(! empty($event['recurrence']) || ! empty($event['recurringEventId']) || empty($event['start']['dateTime']), 422, 'Edit recurring or all-day events in Google Calendar.');
        $from = Carbon::parse($data['start'], $data['timezone']);
        $to = Carbon::parse($data['end'], $data['timezone']);
        abort_if($from->diffInHours($to) > 24, 422, 'Meetings must be at most 24 hours.');
        $url = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($event['calendar_id']).'/events/'.rawurlencode($event['id']);
        $current = $calendar->request($a)->get($url);
        abort_unless($current->successful(), 502, 'Google could not verify the current meeting.');
        abort_unless(hash_equals((string) $current->json('etag', ''), $data['etag']), 409, 'The meeting changed in Google Calendar. Sync and review it again.');
        abort_if($current->json('recurrence') || $current->json('recurringEventId'), 409, 'This event is now recurring. Edit it in Google Calendar.');
        abort_if($current->json('status') === 'cancelled', 409, 'The meeting was already cancelled.');
        abort_unless($calendar->freeExcept($a, $event['calendar_id'], $from, $to, $event['id']), 409, 'Another meeting overlaps this time.');
        $response = $calendar->request($a)->withHeaders(['If-Match' => $data['etag']])->patch($url.'?sendUpdates=all', ['summary' => $data['summary'], 'start' => ['dateTime' => $from->toRfc3339String(), 'timeZone' => $data['timezone']], 'end' => ['dateTime' => $to->toRfc3339String(), 'timeZone' => $data['timezone']]]);
        abort_if($response->status() === 412, 409, 'The meeting changed while editing. Sync and review it again.');
        abort_unless($response->successful(), 502, 'Google did not confirm the update. Review Calendar before retrying.');
        $calendar->persist($a, $event['calendar_id'], $response->json());
        AttributionService::audit('calendar.event_updated', 'connection', $a->id, ['event_id' => $event['id']]);

        return back()->with('success', 'Google Calendar confirmed the updated meeting and attendee notifications.');
    }

    public function cancel(int $id, GoogleCalendar $calendar, NativeClient $store)
    {
        $a = $this->own($id);
        $data = request()->validate(['event_key' => 'required|string|size:64', 'confirmed' => 'accepted']);
        $row = $store->records($a, 'calendar_event')->firstWhere('external_id', $data['event_key']);
        abort_unless($row, 404);
        $event = $row->data;
        $this->allowedCalendar($a, $event['calendar_id']);
        $response = $calendar->request($a)->delete('https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($event['calendar_id']).'/events/'.rawurlencode($event['id']).'?sendUpdates=all');
        abort_unless($response->successful() || $response->status() === 410, 502, 'Google did not confirm cancellation.');
        $event['status'] = 'cancelled';
        $calendar->persist($a, $event['calendar_id'], $event);
        AttributionService::audit('calendar.event_cancelled', 'connection', $a->id, ['event_id' => $event['id']]);

        return back()->with('success', 'Meeting cancelled in Google Calendar.');
    }
}
