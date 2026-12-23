<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Services\CallRecords;

/**
 * Brings a lead's BlackSync AI call history into its file. BlackSync logs new
 * calls itself (POST /api/blacksync/v1/activities), but only for numbers that
 * were already in the CRM when it called; calls made before a contact existed
 * here, or before the CRM was connected, are fetched through the connected
 * BlackSync account (Settings → BlackSync voice platform) and stored exactly as
 * BlackSync would have sent them, so the two never duplicate each other.
 */
class BlacksyncCallHistory
{
    public const PER_RUN = 20;

    public const FRESH_HOURS = 6;

    public function __construct(protected NativeClient $client) {}

    /** The BlackSync account calls are read from, if one is connected and usable. */
    public function connection(): ?Connection
    {
        return app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'native')
            ->whereNotIn('status', ['auth_expired', 'disconnected'])->orderBy('id')->get()
            ->first(fn ($c) => ($c->data['enabled'] ?? true) === true);
    }

    /** Whether this lead's history was looked up recently. */
    public function fresh(int $organizationId): bool
    {
        return Cache::has('blacksync-history:'.$organizationId);
    }

    /**
     * Looks up every phone number on the lead and stores calls not yet in the CRM.
     *
     * @return array{found: int, added: int}
     */
    public function import(int $organizationId, ?Connection $connection = null): array
    {
        $connection ??= $this->connection();
        if (! $connection) {
            return ['found' => 0, 'added' => 0];
        }
        Cache::put('blacksync-history:'.$organizationId, true, now()->addHours(self::FRESH_HOURS));
        $persons = DB::table('persons')->where('organization_id', $organizationId)->get(['id', 'contact_numbers']);
        $byDigits = [];
        foreach ($persons as $person) {
            foreach (json_decode((string) $person->contact_numbers, true) ?: [] as $number) {
                $phone = ContactIdentity::phone(self::e164($number['value'] ?? null));
                if ($phone) {
                    $byDigits[substr($phone, -10)] ??= ['phone' => $phone, 'person' => $person->id];
                }
            }
        }
        $found = $added = 0;
        // Calls search matched but that belong to another number, so they are not fetched again.
        $skipKey = 'blacksync-history-skip:'.$organizationId;
        $skipped = Cache::get($skipKey, []);
        foreach (array_slice($byDigits, 0, 5, true) as $digits => $target) {
            $ids = collect($this->client->call($connection, 'search', ['query' => $target['phone']])['results'] ?? [])
                ->pluck('id')->filter(fn ($id) => is_string($id) && str_starts_with($id, 'call:'))->map(fn ($id) => substr($id, 5))->values();
            $found += $ids->count();
            $wanted = $ids->map(fn ($id) => 'blacksync-call-'.$id)->all() ?: ['-'];
            $known = DB::table('activities')->where('type', 'call')
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(additional, '$.external_id')) IN (".implode(',', array_fill(0, count($wanted), '?')).')', $wanted)
                ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(additional, '$.external_id')) as ext")->pluck('ext')->all();
            foreach ($ids as $id) {
                if ($added >= self::PER_RUN || in_array('blacksync-call-'.$id, $known, true) || in_array($id, $skipped, true)) {
                    continue;
                }
                $call = $this->client->call($connection, 'get_call', ['call_id' => $id]);
                // Search is fuzzy: keep only calls to or from this exact number.
                $other = $call['to_phone'] ?? $call['from_phone'] ?? '';
                if (substr(preg_replace('/\D/', '', (string) $other), -10) !== (string) $digits || ($call['call_type'] ?? '') === 'web') {
                    $skipped[] = $id;

                    continue;
                }
                $this->store($connection, $organizationId, $target['person'], $call);
                $added++;
            }
        }

        Cache::put($skipKey, array_slice(array_values(array_unique($skipped)), -500), now()->addDays(30));

        return ['found' => $found, 'added' => $added];
    }

    /** Stores one call the same way BlackSync logs it through the API. */
    public function store(Connection $connection, int $organizationId, int $personId, array $call): int
    {
        $outcome = (string) ($call['outcome'] ?? '');
        $label = CallRecords::BLACKSYNC[$outcome][0] ?? ucfirst(str_replace('_', ' ', $outcome ?: 'completed'));
        $seconds = (int) ($call['duration_seconds'] ?? 0);
        $start = isset($call['started_at']) ? Carbon::parse($call['started_at']) : now();
        $review = is_array($call['response_analysis'] ?? null) ? $call['response_analysis'] : [];
        $agent = (string) ($call['agent_name'] ?? 'AI agent');
        $transcript = collect(is_array($call['transcript'] ?? null) ? $call['transcript'] : [])
            ->filter(fn ($t) => is_array($t) && in_array($t['role'] ?? null, ['assistant', 'user'], true) && trim((string) ($t['text'] ?? '')) !== '')
            ->map(fn ($t) => ($t['role'] === 'assistant' ? 'Agent' : 'Customer').': '.trim($t['text']))->implode("\n");
        $details = collect(is_array($call['extracted'] ?? null) ? $call['extracted'] : [])
            ->reject(fn ($v, $k) => str_starts_with((string) $k, '_') || $v === null || $v === '' || $v === [] || is_bool($v))
            ->map(fn ($v, $k) => ucfirst(str_replace('_', ' ', (string) $k)).': '.(is_array($v) ? implode(', ', array_filter($v, 'is_scalar')) : $v))
            ->filter(fn ($line) => ! str_ends_with($line, ': '))->take(12);
        $lines = ['BlackSync AI call: '.$label, 'Agent: '.$agent.' · Duration '.intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT)];
        if (! empty($call['agreed_meeting_time'])) {
            $lines[] = 'Meeting: '.$call['agreed_meeting_time'];
        }
        if (! empty($call['summary'])) {
            array_push($lines, '', $call['summary']);
        }
        if (($review['version'] ?? null) === 1) {
            array_push($lines, '', 'Agreed next step: '.str_replace('_', ' ', (string) ($review['next_action'] ?? 'none_agreed')));
            if (! empty($review['evidence_quote'])) {
                $lines[] = 'Contact evidence: '.str_replace("\n", ' ', $review['evidence_quote']);
            }
        }
        if ($details->isNotEmpty()) {
            array_push($lines, '', ...$details->values()->all());
        }
        $url = is_string($call['url'] ?? null) && str_starts_with($call['url'], 'https://') ? $call['url'] : null;
        if ($url) {
            array_push($lines, '', 'Call details and recording: '.$url);
        }
        $additional = array_filter([
            'external_id' => 'blacksync-call-'.$call['id'], 'outcome' => $outcome ?: null, 'outcome_label' => $label,
            'direction' => ($call['call_type'] ?? '') === 'inbound' ? 'inbound' : 'outbound', 'duration_seconds' => $seconds,
            'agent' => $agent, 'summary' => $call['summary'] ?? null, 'transcript' => $transcript ?: null, 'call_url' => $url,
            // Played inline in the CRM as soon as BlackSync includes the audio link with the call.
            'recording_url' => collect([$call['recording_url'] ?? null, $call['recording'] ?? null])->first(fn ($u) => is_string($u) && str_starts_with($u, 'https://')),
            'meeting_time' => $call['agreed_meeting_time'] ?? null, 'connected' => ! in_array($outcome, ['no_answer', 'voicemail', 'screened', 'failed', 'busy'], true),
            'campaign' => $call['campaign_name'] ?? null, 'imported_from' => 'blacksync-history',
        ], fn ($v) => $v !== null);

        return DB::transaction(function () use ($connection, $organizationId, $personId, $call, $label, $lines, $additional, $start, $seconds) {
            $existing = DB::table('activities')->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(additional, '$.external_id')) = ?", ['blacksync-call-'.$call['id']])->lockForUpdate()->value('id');
            if ($existing) {
                return $existing;
            }
            Event::dispatch('activity.create.before');
            $activity = app(ActivityRepository::class)->create([
                'type' => 'call', 'title' => 'AI call: '.$label, 'comment' => implode("\n", $lines), 'is_done' => 1,
                'additional' => json_encode($additional, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'schedule_from' => $start, 'schedule_to' => $start->copy()->addSeconds($seconds), 'user_id' => $connection->user_id,
            ]);
            Event::dispatch('activity.create.after', $activity);
            DB::table('person_activities')->insertOrIgnore(['person_id' => $personId, 'activity_id' => $activity->id]);
            DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organizationId, 'activity_id' => $activity->id]);
            $lead = DB::table('leads')->where('person_id', $personId)->whereNull('closed_at')->orderByDesc('id')->value('id');
            if ($lead) {
                DB::table('lead_activities')->insertOrIgnore(['lead_id' => $lead, 'activity_id' => $activity->id]);
            }
            DB::table('workspace_lead_profiles')->where('organization_id', $organizationId)
                ->where(fn ($q) => $q->whereNull('last_contact_at')->orWhere('last_contact_at', '<', $start))->update(['last_contact_at' => $start]);

            return $activity->id;
        });
    }

    protected static function e164(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if ($digits === '' || str_starts_with(trim((string) $value), '+')) {
            return $value;
        }

        return strlen($digits) === 10 ? '+1'.$digits : (strlen($digits) === 11 && $digits[0] === '1' ? '+'.$digits : '+'.$digits);
    }
}
