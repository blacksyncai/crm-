<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Workspace\Ai\Mistral;
use Webkul\Workspace\Services\CallRecords;

/**
 * Sales and discovery calls a person had themselves (Zoom, Meet, phone), logged with a result, notes and a drafted
 * follow-up. Each one is a done call activity marked sales_call, linked to the lead, contact and deal, so it shows on
 * the lead's file with the other calls. Follow-ups are only drafted, never sent.
 */
class SalesCalls
{
    public const RESULTS = [
        'closed' => ['Closed', 'good'],
        'follow_up' => ['Follow up', 'info'],
        'not_closed' => ['Not closed', 'bad'],
        'no_show' => ['No show', 'muted'],
    ];

    /** Senders and subjects of meeting notes and booking emails that point at a call worth logging. */
    protected const NOTETAKERS = ['bubbles', 'fathom', 'fireflies', 'otter', 'tl;dv', 'tldv', 'read.ai', 'gong', 'grain', 'avoma', 'zoom', 'cal.com', 'calendly'];

    public static function isSalesCall($activity): bool
    {
        return ! empty(self::extra($activity)['sales_call']);
    }

    public static function extra($activity): array
    {
        return is_array($activity->additional ?? null) ? $activity->additional : (json_decode((string) ($activity->additional ?? ''), true) ?: []);
    }

    /** Call activities that may be sales calls; however the JSON was written (spacing, true or 1). Confirm with isSalesCall. */
    public static function query()
    {
        return Activity::query()->where('type', 'call')->where('additional', 'like', '%"sales_call"%');
    }

    /** Logged sales calls the viewer may see, newest first, with their lead and contact. */
    public function list(?array $userIds, string $result = '', string $search = ''): Collection
    {
        $rows = self::query()
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds ?: [0]))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('comment', 'like', "%{$search}%")))
            ->with('user')->orderByDesc('schedule_from')->orderByDesc('id')->limit(200)->get()
            ->filter(fn ($row) => self::isSalesCall($row) && ($result === '' || (self::extra($row)['result'] ?? '') === $result))->take(100)->values();

        return $this->decorate($rows);
    }

    public function decorate(Collection $rows): Collection
    {
        $ids = $rows->pluck('id');
        $orgLinks = DB::table('workspace_organization_activities')->whereIn('activity_id', $ids)->pluck('organization_id', 'activity_id');
        $personLinks = DB::table('person_activities')->whereIn('activity_id', $ids)->pluck('person_id', 'activity_id');
        $dealLinks = DB::table('lead_activities')->whereIn('activity_id', $ids)->pluck('lead_id', 'activity_id');
        $orgs = DB::table('organizations')->whereIn('id', $orgLinks->values())->pluck('name', 'id');
        $people = DB::table('persons')->whereIn('id', $personLinks->values())->get(['id', 'name', 'emails'])->keyBy('id');

        return $rows->map(function ($a) use ($orgLinks, $personLinks, $dealLinks, $orgs, $people) {
            $extra = is_array($a->additional) ? $a->additional : (json_decode((string) $a->additional, true) ?: []);
            $person = $people->get($personLinks[$a->id] ?? 0);
            $result = self::RESULTS[$extra['result'] ?? ''] ?? null;

            return (object) [
                'id' => $a->id, 'title' => $a->title, 'at' => $a->schedule_from ?? $a->created_at, 'notes' => strip_tags((string) $a->comment),
                'result' => $extra['result'] ?? null, 'result_label' => $result[0] ?? 'No result yet', 'tone' => $result[1] ?? 'muted',
                'follow_up' => (string) ($extra['follow_up'] ?? ''), 'recording' => $extra['recording_url'] ?? null, 'kind' => $extra['call_kind'] ?? 'discovery',
                'organization_id' => $orgLinks[$a->id] ?? null, 'organization' => $orgs[$orgLinks[$a->id] ?? 0] ?? null,
                'person_id' => $person?->id, 'person' => $person?->name, 'email' => collect(json_decode((string) ($person?->emails ?? '[]'), true) ?: [])->pluck('value')->filter()->first(),
                'deal_id' => $dealLinks[$a->id] ?? null, 'user' => $a->user?->name, 'drafted' => ! empty($extra['draft_record_id']),
                'score' => CallScore::of($extra, strip_tags((string) $a->comment)), 'audio' => CallRecords::audio($extra['recording_url'] ?? null),
                'minutes' => (int) round(($extra['duration_seconds'] ?? 0) / 60), 'transcript' => is_string($extra['transcript'] ?? null) ? $extra['transcript'] : '',
            ];
        });
    }

    /** Log a sales call. Returns the activity id. */
    public function create(array $data, int $userId): int
    {
        [$orgId, $personId, $dealId] = $this->targets($data);
        $at = isset($data['occurred_at']) ? Carbon::parse($data['occurred_at']) : now();
        $minutes = (int) ($data['duration_minutes'] ?? 30);

        return DB::transaction(function () use ($data, $userId, $orgId, $personId, $dealId, $at, $minutes) {
            $id = DB::table('activities')->insertGetId([
                'title' => Str::limit(trim($data['title'] ?? '') ?: 'Sales call'.($this->label($orgId, $personId) ? ' with '.$this->label($orgId, $personId) : ''), 250, ''),
                'type' => 'call', 'comment' => $data['notes'] ?? null, 'is_done' => 1, 'user_id' => $userId,
                'schedule_from' => $at, 'schedule_to' => $at->copy()->addMinutes($minutes),
                'additional' => json_encode(array_filter([
                    'sales_call' => true, 'result' => $data['result'] ?? null, 'follow_up' => $data['follow_up'] ?? null, 'call_kind' => $data['call_kind'] ?? 'discovery',
                    'recording_url' => $data['recording_url'] ?? null, 'source_email_id' => isset($data['source_email_id']) ? (int) $data['source_email_id'] : null,
                    'duration_seconds' => $minutes * 60, 'direction' => 'outbound',
                ], fn ($v) => $v !== null && $v !== '')),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $orgId && DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $orgId, 'activity_id' => $id]);
            $personId && DB::table('person_activities')->insertOrIgnore(['person_id' => $personId, 'activity_id' => $id]);
            $dealId && DB::table('lead_activities')->insertOrIgnore(['lead_id' => $dealId, 'activity_id' => $id]);
            if ($personId && ! empty($data['source_email_id'])) {
                $this->attachEmails((int) $data['source_email_id'], $personId);
            }

            return $id;
        });
    }

    public function update(int $id, array $data): void
    {
        $row = DB::table('activities')->where('id', $id)->first();
        $extra = json_decode((string) $row->additional, true) ?: [];
        foreach (['result', 'follow_up', 'recording_url', 'call_kind'] as $key) {
            if (array_key_exists($key, $data)) {
                $extra[$key] = $data[$key];
            }
        }
        DB::table('activities')->where('id', $id)->update(array_filter([
            'additional' => json_encode(array_filter($extra, fn ($v) => $v !== null && $v !== '')),
            'comment' => array_key_exists('notes', $data) ? $data['notes'] : null, 'title' => $data['title'] ?? null,
        ], fn ($v) => $v !== null) + ['updated_at' => now()]);
    }

    /** A follow-up email in the person's voice: with the AI model when it is set up, otherwise a plain template. */
    public function draftFollowUp(object $call, string $senderName): string
    {
        $first = Str::before((string) ($call->person ?: 'there'), ' ');
        $ai = app(Mistral::class);
        if ($ai->configured() && trim($call->notes) !== '') {
            $text = rescue(fn () => $ai->chat([
                ['role' => 'system', 'content' => 'Write a short follow-up email after a sales call, from '.$senderName.'. Plain text, no subject line, no placeholders in brackets. Thank them, recap what was agreed in 2-4 short bullets taken only from the notes, and end with one clear next step. Under 160 words. Result of the call: '.$call->result_label.'.'],
                ['role' => 'user', 'content' => 'Call with '.($call->person ?: $call->organization ?: 'the prospect').($call->organization ? ' ('.$call->organization.')' : '')."\nNotes:\n".Str::limit($call->notes, 6000)],
            ], ['max_tokens' => 500]), null, false);
            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }
        $next = match ($call->result) {
            'closed' => "I'll send over everything we need to get you started today.",
            'not_closed' => "If anything changes on your side, I'm one email away.",
            'no_show' => 'Sorry we missed each other. Would another time this week work?',
            default => 'Does a quick call later this week work to go over next steps?',
        };

        return "Hi {$first},\n\nThanks for taking the time to talk today. ".$next."\n\nBest,\n".$senderName;
    }

    /**
     * Calls worth logging that came in by email: meeting-notes recaps (Bubbles, Fathom, Fireflies…) and bookings
     * (Cal.com, Calendly) from the last 30 days, with who it was with and the notes filled in. Ones already logged are left out.
     */
    public function suggestions($emailQuery): Collection
    {
        $logged = DB::table('activities')->where('additional', 'like', '%"source_email_id":%')->pluck('additional')
            ->map(fn ($a) => (int) (json_decode((string) $a, true)['source_email_id'] ?? 0))->filter()->flip();

        return $emailQuery->where('created_at', '>=', now()->subDays(30))
            ->where(function ($q) {
                foreach (self::NOTETAKERS as $n) {
                    $q->orWhere('name', 'like', "%{$n}%")->orWhere('from', 'like', "%{$n}%");
                }
                $q->orWhere('subject', 'like', '%discovery call%')->orWhere('subject', 'like', '%meeting summary%')->orWhere('subject', 'like', '%meeting notes%');
            })
            ->orderByDesc('created_at')->limit(40)->get()
            // Reminders, reschedules and cancellations are about a call, not a record of one.
            ->reject(fn ($e) => isset($logged[$e->id]) || preg_match('/\b(reminder|tomorrow|starting soon|starts in|reschedul|cancel+ed)\b/i', (string) $e->subject))
            ->map(function ($e) {
                $who = $this->counterpart((string) $e->subject);
                $person = $who ? DB::table('persons')->where('name', 'like', $who)->orWhere('name', 'like', $who.'%')->first(['id', 'name', 'organization_id']) : null;
                $text = $this->text((string) $e->reply);

                return (object) ['email_id' => $e->id, 'subject' => $e->subject, 'from' => $e->name, 'at' => $e->created_at, 'who' => $who,
                    'person_id' => $person?->id, 'person' => $person?->name, 'organization_id' => $person?->organization_id,
                    'organization' => $person?->organization_id ? DB::table('organizations')->where('id', $person->organization_id)->value('name') : null,
                    'notes' => Str::limit($text, 8000, '…'), 'recording' => $this->recordingLink((string) $e->reply),
                    'notetaker' => ! preg_match('/cal\.com|calendly|appointment booked|new event|confirmed/i', $e->name.' '.$e->subject)];
            })
            ->reject(fn ($s) => $s->person_id && self::query()->whereBetween('schedule_from', [Carbon::parse($s->at)->subDays(2), Carbon::parse($s->at)->addDays(2)])
                ->whereIn('id', DB::table('person_activities')->where('person_id', $s->person_id)->select('activity_id'))->get()->contains(fn ($a) => self::isSalesCall($a)))
            ->unique(fn ($s) => mb_strtolower((string) $s->who) ?: $s->email_id)->take(15)->values();
    }

    /**
     * Put the email the call was logged from on the contact's lead, with other unattached emails from the last 30 days
     * that name the same person (the booking, the recap), so they show on the lead. Emails already on a record stay put.
     */
    public function attachEmails(int $emailId, int $personId): int
    {
        $source = DB::table('emails')->where('id', $emailId)->first(['id', 'subject', 'person_id']);
        if (! $source) {
            return 0;
        }
        $ids = [$source->id];
        if ($who = $this->counterpart((string) $source->subject)) {
            $ids = array_merge($ids, DB::table('emails')->whereNull('parent_id')->whereNull('person_id')->where('created_at', '>=', now()->subDays(30))
                ->where('subject', 'like', '%'.addcslashes($who, '%_\\').'%')->limit(20)->pluck('id')->all());
        }
        $ids = array_values(array_unique($ids));

        return DB::table('emails')->whereIn('id', $ids)->whereNull('person_id')->update(['person_id' => $personId])
            + DB::table('emails')->whereIn('parent_id', $ids)->whereNull('person_id')->update(['person_id' => $personId]);
    }

    /** "Discovery Call between BlackSync and Linwood Burns" → "Linwood Burns". */
    public function counterpart(string $subject): ?string
    {
        $patterns = ['/between\s+.+?\s+and\s+(.+?)(?:\s+[-–—|(].*)?$/i', '/appointment booked:\s*(.+)$/i', '/(?:meeting|call) with\s+(.+?)(?:\s+[-–—|(].*)?$/i', '/^(.+?)\s+and\s+.+?:\s/i'];
        foreach ($patterns as $p) {
            if (preg_match($p, trim($subject), $m)) {
                $name = trim($m[1], " \t.,:;!\"'");

                return $name !== '' && mb_strlen($name) <= 80 ? $name : null;
            }
        }

        return null;
    }

    protected function text(string $html): string
    {
        $html = preg_replace(['/<(script|style)\b[^>]*>.*?<\/\1>/is', '/<br\s*\/?>/i', '/<\/(p|div|li|h\d|tr)>/i', '/<li[^>]*>/i'], ['', "\n", "\n", '• '], $html);

        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5))));
    }

    protected function recordingLink(string $html): ?string
    {
        preg_match_all('/<a\b[^>]*href=["\'](https:\/\/[^"\']+)["\'][^>]*>(.*?)<\/a>/is', $html, $m, PREG_SET_ORDER);
        foreach ($m as $link) {
            if (preg_match('/record|watch|view (the )?meeting|replay/i', strip_tags($link[2]).' '.$link[1])) {
                return html_entity_decode($link[1]);
            }
        }

        return null;
    }

    protected function targets(array $data): array
    {
        $personId = ! empty($data['person_id']) ? (int) $data['person_id'] : null;
        $orgId = ! empty($data['organization_id']) ? (int) $data['organization_id'] : ($personId ? DB::table('persons')->where('id', $personId)->value('organization_id') : null);
        $personId ??= $orgId ? DB::table('persons')->where('organization_id', $orgId)->orderBy('id')->value('id') : null;
        $dealId = ! empty($data['deal_id']) ? (int) $data['deal_id'] : null;
        if (! $dealId && $personId) {
            $dealId = DB::table('leads as l')->join('lead_pipeline_stages as s', 's.id', '=', 'l.lead_pipeline_stage_id')->where('l.person_id', $personId)
                ->whereNotIn('s.code', ['won', 'lost'])->orderByDesc('l.updated_at')->value('l.id');
        }

        return [$orgId, $personId, $dealId];
    }

    protected function label(?int $orgId, ?int $personId): ?string
    {
        return ($personId ? DB::table('persons')->where('id', $personId)->value('name') : null) ?? ($orgId ? DB::table('organizations')->where('id', $orgId)->value('name') : null);
    }
}
