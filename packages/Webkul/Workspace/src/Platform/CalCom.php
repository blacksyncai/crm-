<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Models\Connection;

/**
 * Cal.com by API key: each person pastes their own key, and their bookings come in every few minutes as leads,
 * contacts and meetings on the CRM calendar, with a deal at the stage they chose (Discovery Booked by default).
 * Bookings go through the same intake as Cal.com's signed webhooks, so a booking is handled once either way.
 */
class CalCom
{
    public const API = 'https://api.cal.com/v2';

    public const VERSION = '2024-08-13';

    /** Who the key belongs to, or an error message. */
    public function verify(string $key): array
    {
        $response = Http::withToken($key)->acceptJson()->timeout(15)->get(self::API.'/me');
        if ($response->status() === 401 || $response->status() === 403) {
            return ['error' => 'Cal.com didn\'t accept that API key. Copy it again from Cal.com › Settings › Developer › API keys.'];
        }
        if (! $response->successful()) {
            return ['error' => 'Cal.com answered '.$response->status().'. Try again in a minute.'];
        }
        $me = $response->json('data') ?? [];

        return ['email' => $me['email'] ?? null, 'name' => $me['name'] ?? ($me['username'] ?? null), 'username' => $me['username'] ?? null];
    }

    protected function http(string $key, string $version)
    {
        return Http::withToken($key)->withHeaders(['cal-api-version' => $version])->acceptJson()->timeout(20);
    }

    /** The person's event types, for booking from the CRM. */
    public function eventTypes(Connection $connection): array
    {
        $key = $connection->credentials['api_key'] ?? null;
        if (! $key) {
            return [];
        }
        $response = $this->http($key, '2024-06-14')->get(self::API.'/event-types');
        $types = $response->successful() ? ($response->json('data') ?? []) : [];
        // Older accounts answer with event type groups.
        if (isset($types['eventTypeGroups'])) {
            $types = collect($types['eventTypeGroups'])->flatMap(fn ($g) => $g['eventTypes'] ?? [])->all();
        }

        return collect($types)->filter(fn ($t) => ! empty($t['id']) && empty($t['hidden']))->map(fn ($t) => [
            'id' => (string) $t['id'], 'title' => $t['title'] ?? 'Meeting', 'minutes' => $t['lengthInMinutes'] ?? ($t['length'] ?? null),
            'url' => ! empty($connection->data['username']) && ! empty($t['slug']) ? 'https://cal.com/'.$connection->data['username'].'/'.$t['slug'] : null,
        ])->values()->all();
    }

    /** Open start times (UTC ISO) for one event type over the next days, grouped by local day. */
    public function slots(Connection $connection, string $eventTypeId, string $timeZone, int $days = 7): array
    {
        $key = $connection->credentials['api_key'] ?? null;
        if (! $key) {
            return [];
        }
        $start = now($timeZone)->startOfDay();
        $response = $this->http($key, '2024-09-04')->get(self::API.'/slots', [
            'eventTypeId' => $eventTypeId, 'start' => $start->toDateString(), 'end' => $start->copy()->addDays($days)->toDateString(), 'timeZone' => $timeZone,
        ]);
        if (! $response->successful()) {
            throw new \RuntimeException($response->status() === 401 ? 'Cal.com no longer accepts the API key. Connect it again in Settings.' : 'Cal.com answered '.$response->status().' while looking up open times.');
        }

        return collect($response->json('data') ?? [])->map(fn ($day) => collect($day)->map(fn ($slot) => is_array($slot) ? ($slot['start'] ?? null) : $slot)->filter()
            ->filter(fn ($t) => Carbon::parse($t)->isFuture())->values()->all())->filter()->all();
    }

    /** Book a time on the person's Cal.com for a guest. Cal.com sends its usual confirmation emails. */
    public function book(Connection $connection, string $eventTypeId, string $start, string $name, string $email, string $timeZone): array
    {
        $key = $connection->credentials['api_key'] ?? null;
        abort_unless($key, 422, 'Cal.com isn\'t connected.');
        $response = $this->http($key, '2024-08-13')->post(self::API.'/bookings', [
            'start' => Carbon::parse($start)->utc()->toIso8601ZuluString(), 'eventTypeId' => (int) $eventTypeId,
            'attendee' => ['name' => $name, 'email' => $email, 'timeZone' => $timeZone],
        ]);
        if (! $response->successful()) {
            $message = $response->json('error.message') ?? $response->json('message');
            throw new \RuntimeException('Cal.com couldn\'t book that time'.(is_string($message) ? ': '.$message : ' ('.$response->status().')').'.');
        }

        return $response->json('data') ?? [];
    }

    /** The stage new bookings land in when none was picked: one named like "Discovery … booked". */
    public static function defaultStage(): ?object
    {
        return DB::table('lead_pipeline_stages')->where('name', 'like', '%discovery%book%')->orderBy('lead_pipeline_id')->first()
            ?? DB::table('lead_pipeline_stages')->where('name', 'like', '%discovery%')->orderBy('lead_pipeline_id')->first();
    }

    /** Pull bookings from the last 30 days and ahead; returns how many were new or changed. */
    public function sync(Connection $connection): int
    {
        $key = $connection->credentials['api_key'] ?? null;
        if (! $key) {
            return 0;
        }
        $response = $this->http($key, self::VERSION)
            ->get(self::API.'/bookings', ['afterStart' => now()->subDays(30)->toIso8601String(), 'take' => 100, 'sortStart' => 'desc']);
        $data = $connection->data ?? [];
        if (! $response->successful()) {
            $data['last_error'] = $response->status() === 401 ? 'Cal.com no longer accepts the API key. Connect it again.' : 'Cal.com answered '.$response->status().'.';
            $connection->update(['data' => $data, 'status' => $response->status() === 401 ? 'auth_expired' : 'degraded']);

            return 0;
        }
        $owner = strtolower((string) ($data['account_email'] ?? ''));
        $count = 0;
        foreach ($response->json('data') ?? [] as $booking) {
            $guest = collect($booking['attendees'] ?? [])->first(fn ($a) => ! empty($a['email']) && strtolower($a['email']) !== $owner);
            if (! $guest || empty($booking['uid']) || empty($booking['start'])) {
                continue;
            }
            $cancelled = in_array($booking['status'] ?? '', ['cancelled', 'rejected'], true);
            $answers = $booking['bookingFieldsResponses'] ?? [];
            $payload = ['triggerEvent' => $cancelled ? 'BOOKING_CANCELLED' : 'BOOKING_CREATED', 'payload' => [
                'uid' => (string) $booking['uid'], 'title' => $booking['title'] ?? 'Discovery call',
                'startTime' => $booking['start'], 'endTime' => $booking['end'] ?? $booking['start'],
                'location' => $booking['meetingUrl'] ?? ($booking['location'] ?? null),
                'attendees' => [['name' => $guest['name'] ?? $guest['email'], 'email' => $guest['email']]],
                'responses' => ['company' => ['value' => is_string($answers['company'] ?? null) ? $answers['company'] : null]],
            ]];
            $id = 'api:'.$booking['uid'].':'.substr(hash('sha256', json_encode($payload)), 0, 16);
            if (DB::table('workspace_external_events')->where('connection_id', $connection->id)->where('external_id', $id)->exists()) {
                continue;
            }
            app(EventInbox::class)->receive($connection, $id, $payload['triggerEvent'], $payload);
            $count++;
        }
        $data['last_error'] = null;
        $data['last_sync_at'] = now()->toIso8601String();
        $connection->update(['data' => $data, 'status' => 'connected', 'synced_at' => now()]);

        return $count;
    }
}
