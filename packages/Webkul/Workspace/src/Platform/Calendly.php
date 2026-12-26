<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Workspace\Models\Connection;

/**
 * Calendly by personal access token: each person pastes their own token, and their Calendly bookings come in every
 * few minutes as leads, contacts and meetings on the CRM calendar, through the same intake as Cal.com bookings.
 * Booking from the CRM opens the person's own Calendly page with the lead's name and email filled in.
 */
class Calendly
{
    public const API = 'https://api.calendly.com';

    public const TOKEN_PAGE = 'https://calendly.com/integrations/api_webhooks';

    protected function http(string $token)
    {
        return Http::withToken($token)->acceptJson()->timeout(20);
    }

    /** Who the token belongs to, or an error message. */
    public function verify(string $token): array
    {
        $response = $this->http($token)->get(self::API.'/users/me');
        if (in_array($response->status(), [401, 403], true)) {
            return ['error' => 'Calendly didn\'t accept that token. Make a new one in Calendly › Integrations › API & Webhooks and paste it again.'];
        }
        if (! $response->successful()) {
            return ['error' => 'Calendly answered '.$response->status().'. Try again in a minute.'];
        }
        $me = $response->json('resource') ?? [];

        return ['uri' => $me['uri'] ?? null, 'email' => $me['email'] ?? null, 'name' => $me['name'] ?? null, 'scheduling_url' => $me['scheduling_url'] ?? null];
    }

    /** The person's active event types, for booking from the CRM. */
    public function eventTypes(Connection $connection): array
    {
        $token = $connection->credentials['token'] ?? null;
        $user = $connection->data['user_uri'] ?? null;
        if (! $token || ! $user) {
            return [];
        }
        $response = $this->http($token)->get(self::API.'/event_types', ['user' => $user, 'active' => 'true', 'count' => 50]);

        return $response->successful() ? collect($response->json('collection') ?? [])->map(fn ($t) => [
            'id' => $t['uri'] ?? '', 'title' => $t['name'] ?? 'Meeting', 'minutes' => $t['duration'] ?? null, 'url' => $t['scheduling_url'] ?? null,
        ])->filter(fn ($t) => $t['url'])->values()->all() : [];
    }

    /** A Calendly link with the guest's name and email already filled in. */
    public static function prefill(string $url, ?string $name, ?string $email): string
    {
        $query = array_filter(['name' => $name, 'email' => $email]);

        return $query ? $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query) : $url;
    }

    /** Pull bookings from the last 30 days and ahead; returns how many were new or changed. */
    public function sync(Connection $connection): int
    {
        $token = $connection->credentials['token'] ?? null;
        $user = $connection->data['user_uri'] ?? null;
        if (! $token || ! $user) {
            return 0;
        }
        $response = $this->http($token)->get(self::API.'/scheduled_events', ['user' => $user, 'min_start_time' => now()->subDays(30)->toIso8601ZuluString(), 'count' => 100, 'sort' => 'start_time:desc']);
        $data = $connection->data ?? [];
        if (! $response->successful()) {
            $data['last_error'] = $response->status() === 401 ? 'Calendly no longer accepts the token. Connect it again.' : 'Calendly answered '.$response->status().'.';
            $connection->update(['data' => $data, 'status' => $response->status() === 401 ? 'auth_expired' : 'degraded']);

            return 0;
        }
        $owner = strtolower((string) ($data['account_email'] ?? ''));
        $count = 0;
        foreach ($response->json('collection') ?? [] as $booking) {
            $uid = basename((string) ($booking['uri'] ?? ''));
            if (! $uid || empty($booking['start_time'])) {
                continue;
            }
            $invitees = $this->http($token)->get(($booking['uri']).'/invitees', ['count' => 10]);
            $guest = collect($invitees->successful() ? ($invitees->json('collection') ?? []) : [])
                ->first(fn ($i) => ! empty($i['email']) && strtolower($i['email']) !== $owner);
            if (! $guest) {
                continue;
            }
            $cancelled = ($booking['status'] ?? '') === 'canceled' || ($guest['status'] ?? '') === 'canceled';
            $company = collect($guest['questions_and_answers'] ?? [])->first(fn ($qa) => preg_match('/company|business|organi[sz]ation/i', (string) ($qa['question'] ?? '')));
            $location = $booking['location'] ?? [];
            $payload = ['triggerEvent' => $cancelled ? 'BOOKING_CANCELLED' : 'BOOKING_CREATED', 'payload' => [
                'uid' => $uid, 'title' => $booking['name'] ?? 'Meeting',
                'startTime' => $booking['start_time'], 'endTime' => $booking['end_time'] ?? $booking['start_time'],
                'location' => $location['join_url'] ?? ($location['location'] ?? null),
                'attendees' => [['name' => $guest['name'] ?? $guest['email'], 'email' => $guest['email']]],
                'responses' => ['company' => ['value' => is_string($company['answer'] ?? null) ? mb_substr($company['answer'], 0, 190) : null]],
            ]];
            $id = 'api:'.$uid.':'.substr(hash('sha256', json_encode($payload)), 0, 16);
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
