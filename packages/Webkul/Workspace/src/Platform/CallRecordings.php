<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;

/**
 * Recordings of BlackSync AI calls. blacksync.si sends a signed playback link with each call
 * (https://blacksync.si/api/recordings/{call}?exp=…&sig=…). The link expires, so the CRM plays it through its own
 * address and asks BlackSync for a fresh one when the stored link has run out, and older calls get their link filled in.
 */
class CallRecordings
{
    /** Keys a calling app may use for the recording link, in the payload or inside additional. */
    public const KEYS = ['recording_url', 'recordingUrl', 'recording', 'playback_url', 'playbackUrl', 'playback', 'audio_url', 'audioUrl', 'call_recording_url'];

    protected const UUID = '/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i';

    /** The first https recording link among the known keys, or null. */
    public static function pick(array ...$sources): ?string
    {
        foreach ($sources as $source) {
            foreach (self::KEYS as $key) {
                $value = $source[$key] ?? null;
                if (is_array($value)) {
                    $value = $value['url'] ?? null;
                }
                if (is_string($value) && str_starts_with($value, 'https://') && strlen($value) <= 2000) {
                    return $value;
                }
            }
        }

        return null;
    }

    /** The BlackSync call id behind an activity's details, from its external id or one of its links. */
    public static function callId(array $extra): ?string
    {
        foreach ([$extra['external_id'] ?? null, $extra['call_url'] ?? null, $extra['recording_url'] ?? null] as $value) {
            if (is_string($value) && preg_match(self::UUID, $value, $m)) {
                return strtolower($m[1]);
            }
        }

        return null;
    }

    public static function isBlacksync(?string $url): bool
    {
        return is_string($url) && strtolower((string) parse_url($url, PHP_URL_HOST)) === 'blacksync.si';
    }

    /** Whether a signed link is still good for at least a few minutes (links without an expiry count as good). */
    public static function usable(?string $url): bool
    {
        if (! is_string($url) || $url === '') {
            return false;
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return ! isset($query['exp']) || (int) $query['exp'] > time() + 300;
    }

    /** A playable link for this call activity: the stored one while it is good, otherwise a fresh one from BlackSync. */
    public function url(object $activity): ?string
    {
        $extra = json_decode((string) ($activity->additional ?? ''), true) ?: [];
        $stored = $extra['recording_url'] ?? null;
        if (self::usable($stored)) {
            return $stored;
        }
        $fresh = $this->fetch(self::callId($extra));
        if ($fresh) {
            $this->save($activity->id, $fresh);

            return $fresh;
        }

        return is_string($stored) ? $stored : null;
    }

    /** Asks the connected BlackSync account for the call's current recording link. */
    public function fetch(?string $callId): ?string
    {
        $history = app(BlacksyncCallHistory::class);
        $connection = $callId ? $history->connection() : null;
        if (! $connection) {
            return null;
        }
        $call = rescue(fn () => app(NativeClient::class)->call($connection, 'get_call', ['call_id' => $callId]), [], false);

        return self::pick(is_array($call) ? $call : []);
    }

    public function save(int $activityId, string $url): void
    {
        DB::table('activities')->where('id', $activityId)
            ->update(['additional' => DB::raw("JSON_SET(COALESCE(additional, '{}'), '$.recording_url', ".DB::getPdo()->quote($url).')')]);
    }

    /**
     * Fills in the recording link on BlackSync calls that have none yet, newest first.
     *
     * @return array{checked: int, added: int}
     */
    public function backfill(int $limit = 100): array
    {
        $rows = DB::table('activities')->where('type', 'call')
            ->whereNull(DB::raw("JSON_EXTRACT(additional, '$.recording_url')"))
            ->whereNull(DB::raw("JSON_EXTRACT(additional, '$.recording_checked_at')"))
            ->where(fn ($q) => $q->where('additional', 'like', '%blacksync%'))
            ->orderByDesc('id')->limit($limit)->get(['id', 'additional']);
        $checked = $added = 0;
        foreach ($rows as $row) {
            $id = self::callId(json_decode((string) $row->additional, true) ?: []);
            if (! $id) {
                DB::table('activities')->where('id', $row->id)
                    ->update(['additional' => DB::raw("JSON_SET(COALESCE(additional, '{}'), '$.recording_checked_at', ".time().')')]);

                continue;
            }
            $checked++;
            if ($url = $this->fetch($id)) {
                $this->save($row->id, $url);
                $added++;
            } else {
                // BlackSync has no recording for it (or it was not reachable): don't ask again on every run.
                DB::table('activities')->where('id', $row->id)
                    ->update(['additional' => DB::raw("JSON_SET(COALESCE(additional, '{}'), '$.recording_checked_at', ".time().')')]);
            }
        }

        return ['checked' => $checked, 'added' => $added];
    }
}
