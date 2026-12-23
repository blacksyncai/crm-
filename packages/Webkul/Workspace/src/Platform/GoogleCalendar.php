<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Services\Mailboxes;

class GoogleCalendar
{
    public function request(Connection $account)
    {
        return Http::withToken(app(Mailboxes::class)->token($account))->timeout(25);
    }

    /** A Calendar API GET that gets a fresh token once when Google says the old one expired. */
    public function get(Connection $account, string $url, array $query = [])
    {
        $response = $this->request($account)->get($url, $query);
        if ($response->status() === 401) {
            $response = Http::withToken(app(Mailboxes::class)->token($account, true))->timeout(25)->get($url, $query);
        }

        return $response;
    }

    /** What went wrong, in words the person can act on. Never includes the response body. */
    public function explain($response): string
    {
        $reason = app(Mailboxes::class)->googleReason($response);

        return match (true) {
            in_array($reason, ['accessNotConfigured', 'SERVICE_DISABLED'], true) => 'The Google Calendar API is turned off in the Google Cloud project behind this CRM\'s Google sign-in. Turn on "Google Calendar API" there, then press Sync now.',
            in_array($reason, ['insufficientPermissions', 'PERMISSION_DENIED', 'ACCESS_TOKEN_SCOPE_INSUFFICIENT'], true) => 'Google did not grant calendar access. Reconnect and tick both calendar boxes on Google\'s permission screen.',
            $response->status() === 401 => 'Google sign-in for this calendar expired. Reconnect it.',
            in_array($reason, ['rateLimitExceeded', 'userRateLimitExceeded', 'RESOURCE_EXHAUSTED'], true) || $response->status() === 429 => 'Google is rate limiting calendar requests. It will retry on its own.',
            default => 'Google Calendar answered '.$response->status().' ('.$reason.').',
        };
    }

    public function calendars(Connection $account): array
    {
        $r = $this->get($account, 'https://www.googleapis.com/calendar/v3/users/me/calendarList', ['maxResults' => 100]);
        if (! $r->successful()) {
            throw new IntegrationException($this->explain($r));
        }

        return array_map(fn ($c) => collect($c)->only(['id', 'summary', 'timeZone', 'accessRole', 'primary'])->all(), $r->json('items', []));
    }

    public function sync(Connection $account): void
    {
        $state = $account->data ?? [];
        $calendars = $this->calendars($account);
        $state['calendars'] = $calendars;
        // Until the person picks calendars, read every calendar they own or can edit (not read-only ones like holidays).
        $ids = array_column($calendars, 'id');
        $selected = ! empty($state['calendars_chosen']) ? array_values(array_intersect($state['selected_calendar_ids'] ?? [], $ids))
            : array_column(array_filter($calendars, fn ($c) => ($c['primary'] ?? false) || in_array($c['accessRole'] ?? '', ['owner', 'writer'], true)), 'id');
        if (! $selected) {
            $selected = array_slice($ids, 0, 1);
        }
        $state['selected_calendar_ids'] = $selected;
        if (! $selected) {
            throw new IntegrationException('No authorized Google calendars are available.');
        }
        foreach ($selected as $calendarId) {
            if (! in_array($calendarId, $ids, true)) {
                continue;
            }
            $cursor = $state['sync'][$calendarId] ?? [];
            $query = ['maxResults' => 100, 'singleEvents' => 'true', 'showDeleted' => 'true'];
            if (! empty($cursor['token'])) {
                $query['syncToken'] = $cursor['token'];
            } else {
                $cursor['window_start'] ??= now()->subDays(30)->toRfc3339String();
                $cursor['window_end'] ??= now()->addDays(120)->toRfc3339String();
                $query['timeMin'] = $cursor['window_start'];
                $query['timeMax'] = $cursor['window_end'];
            }
            if (! empty($cursor['page'])) {
                $query['pageToken'] = $cursor['page'];
            }
            $response = $this->get($account, 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($calendarId).'/events', $query);
            if ($response->status() === 410) {
                unset($state['sync'][$calendarId]);
                $state['last_error'] = 'Google sync cursor expired. Reconciliation is queued.';
                $account->update(['data' => $state, 'status' => 'degraded']);

                return;
            }
            if (! $response->successful()) {
                throw new IntegrationException($this->explain($response));
            }
            foreach ($response->json('items', []) as $event) {
                $this->persist($account, $calendarId, $event);
            }
            if ($response->json('nextPageToken')) {
                $cursor['page'] = $response->json('nextPageToken');
            } else {
                unset($cursor['page'],$cursor['window_start'],$cursor['window_end']);
                $cursor['token'] = $response->json('nextSyncToken') ?? $cursor['token'] ?? null;
            }
            $state['sync'][$calendarId] = $cursor;
        }
        $state['last_attempt_at'] = now()->toIso8601String();
        $state['last_error'] = null;
        $complete = ! collect($state['sync'] ?? [])->contains(fn ($cursor) => ! empty($cursor['page']));
        $account->update(['data' => $state, 'status' => $complete ? 'connected' : 'queued', 'synced_at' => $complete ? now() : $account->synced_at]);
    }

    public function persist(Connection $account, string $calendarId, array $event): void
    {
        $key = hash('sha256', $calendarId.'|'.$event['id']);
        app(NativeClient::class)->store($account, 'calendar_event', $key, $event + ['calendar_id' => $calendarId]);
        $eventKey = 'gcal:'.$account->id.':'.$key;
        $link = DB::table('workspace_task_triggers')->where('trigger_key', $eventKey)->first();
        if (($event['status'] ?? '') === 'cancelled') {
            if ($link) {
                app(ActivityRepository::class)->update(['is_done' => 1, 'comment' => 'Cancelled in Google Calendar.'], $link->activity_id);
            }

            return;
        }
        if (empty($event['start']['dateTime']) || empty($event['end']['dateTime'])) {
            return;
        }
        $organizationId = (int) ($event['extendedProperties']['private']['crmOrganizationId'] ?? 0);
        if ($organizationId && ! DB::table('organizations')->where('id', $organizationId)->where('user_id', $account->user_id)->exists()) {
            $organizationId = 0;
        }
        $contact = null;
        if (! $organizationId) {
            $matches = collect();
            foreach ($event['attendees'] ?? [] as $attendee) {
                $email = ContactIdentity::email($attendee['email'] ?? null);
                if (! $email || $email === strtolower($account->address)) {
                    continue;
                }$matches = $matches->merge(app(ContactIdentity::class)->matches($email, null, [$account->user_id]));
            }
            $matches = $matches->unique('id');
            if ($matches->count() === 1) {
                $contact = $matches->first();
                $organizationId = (int) $contact->organization_id;
            }
        }
        if (! $organizationId) {
            return;
        }
        $from = Carbon::parse($event['start']['dateTime']);
        $to = Carbon::parse($event['end']['dateTime']);
        $activity = $link ? app(ActivityRepository::class)->find($link->activity_id) : null;
        if (! $activity) {
            // Cal.com may already have created this meeting. Match the actual company and exact times instead of duplicating it.
            $activity = app(ActivityRepository::class)->getModel()->newQuery()->where('type', 'meeting')->where('schedule_from', $from)->where('schedule_to', $to)->whereIn('id', DB::table('workspace_organization_activities')->where('organization_id', $organizationId)->select('activity_id'))->first();
        }
        $values = ['type' => 'meeting', 'title' => mb_substr($event['summary'] ?? 'Calendar meeting', 0, 255), 'comment' => 'Google Calendar: '.($event['hangoutLink'] ?? $event['htmlLink'] ?? '')."\n".mb_substr(strip_tags($event['description'] ?? ''), 0, 40000), 'user_id' => $account->user_id, 'schedule_from' => $from, 'schedule_to' => $to, 'is_done' => $to->isPast() ? 1 : 0];
        if ($activity) {
            $activity->update($values);
        } else {
            $activity = app(ActivityRepository::class)->create($values);
            if ($contact) {
                $activity->persons()->attach($contact->id);
            }
        }
        DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organizationId, 'activity_id' => $activity->id]);
        DB::table('workspace_task_triggers')->insertOrIgnore(['trigger_key' => $eventKey, 'activity_id' => $activity->id, 'source_type' => 'google_calendar', 'source_id' => $event['id'], 'created_at' => now()]);
    }

    public function freeExcept(Connection $account, string $calendarId, Carbon $from, Carbon $to, string $eventId): bool
    {
        $page = null;
        for ($i = 0; $i < 10; $i++) {
            $r = $this->request($account)->get('https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($calendarId).'/events', array_filter(['timeMin' => $from->toRfc3339String(), 'timeMax' => $to->toRfc3339String(), 'singleEvents' => 'true', 'maxResults' => 250, 'pageToken' => $page]));
            if (! $r->successful()) {
                throw new IntegrationException('Calendar conflicts could not be verified.');
            }
            foreach ($r->json('items', []) as $event) {
                if (($event['id'] ?? '') !== $eventId && ($event['status'] ?? '') !== 'cancelled' && ($event['transparency'] ?? '') !== 'transparent' && (collect($event['attendees'] ?? [])->firstWhere('self', true)['responseStatus'] ?? '') !== 'declined') {
                    return false;
                }
            }
            $page = $r->json('nextPageToken');
            if (! $page) {
                return true;
            }
        }
        throw new IntegrationException('Too many events to verify conflicts safely. Use Google Calendar.');
    }

    public function free(Connection $account, string $calendarId, Carbon $from, Carbon $to): bool
    {
        $r = $this->request($account)->post('https://www.googleapis.com/calendar/v3/freeBusy', ['timeMin' => $from->toRfc3339String(), 'timeMax' => $to->toRfc3339String(), 'items' => [['id' => $calendarId]]]);
        if (! $r->successful()) {
            throw new IntegrationException('Calendar availability could not be verified.');
        }$calendar = $r->json('calendars')[$calendarId] ?? null;
        if (! $calendar || ! empty($calendar['errors'])) {
            throw new IntegrationException('Calendar availability is unavailable.');
        }

        return empty($calendar['busy']);
    }
}
