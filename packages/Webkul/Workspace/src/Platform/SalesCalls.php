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
            // Reminders, reschedules and cancellations are about a call, not a record of one; account and marketing mail is not a call at all.
            ->reject(fn ($e) => isset($logged[$e->id]) || preg_match('/\b(reminder|tomorrow|starting soon|starts in|reschedul|cancel+ed)\b/i', (string) $e->subject) || self::junk((string) $e->subject))
            ->reject(fn ($e) => self::fromNotetaker($e) && ! self::isRecap($e, $this->text((string) $e->reply)))
            ->map(function ($e) {
                $who = $this->counterpart((string) $e->subject);
                $text = $this->text((string) $e->reply);
                $person = $this->matchPerson($who, $text, (string) $e->reply) ?? (self::isRecap($e, $text) ? $this->bookedPerson(Carbon::parse($e->created_at)) : null);

                return (object) ['email_id' => $e->id, 'subject' => $e->subject, 'from' => $e->name, 'at' => $e->created_at, 'who' => $who,
                    'person_id' => $person?->id, 'person' => $person?->name, 'organization_id' => $person?->organization_id,
                    'organization' => $person?->organization_id ? DB::table('organizations')->where('id', $person->organization_id)->value('name') : null,
                    'notes' => Str::limit($text, 8000, '…'), 'recording' => $this->recordingLink((string) $e->reply),
                    'notetaker' => ! preg_match('/cal\.com|calendly|appointment booked|new event|confirmed|accepted:/i', $e->name.' '.$e->subject), 'recap' => self::isRecap($e, $text)];
            })
            ->reject(fn ($s) => $s->person_id && self::query()->whereBetween('schedule_from', [Carbon::parse($s->at)->subDays(2), Carbon::parse($s->at)->addDays(2)])
                ->whereIn('id', DB::table('person_activities')->where('person_id', $s->person_id)->select('activity_id'))->get()->contains(fn ($a) => self::isSalesCall($a)))
            ->unique(fn ($s) => mb_strtolower((string) $s->who) ?: $s->email_id)->take(15)->values();
    }

    /** Account, billing and marketing mail from note-takers and booking tools: never a call. */
    public static function junk(string $subject): bool
    {
        return (bool) preg_match('/api key|privacy|terms of (service|use)|password|verify your|welcome to|invoice|receipt|payment|trial|upgrade|premium|did you\?|newsletter|what\'s new|webinar|security alert|plan limit|free plan|went basic|never miss|wants to record/i', $subject);
    }

    /** A note-taker's write-up of a meeting that happened (Fathom, Fireflies, Otter…), not a booking or an ad. */
    public static function fromNotetaker(object $email): bool
    {
        $from = $email->from ?? '';
        $by = mb_strtolower(($email->name ?? '').' '.(is_array($from) ? implode(' ', $from) : (string) $from));

        return collect(['bubbles', 'fathom', 'fireflies', 'otter', 'tl;dv', 'tldv', 'read.ai', 'gong', 'grain', 'avoma'])->contains(fn ($n) => str_contains($by, $n));
    }

    public static function isRecap(object $email, string $text): bool
    {
        return self::fromNotetaker($email) && ! self::junk((string) $email->subject)
            && (bool) preg_match('/recap|summary|meeting notes|action items|between .+ and /i', (string) $email->subject)
            && (bool) preg_match('/meeting purpose|key takeaways|action items|summary|next steps/i', $text);
    }

    /**
     * Who a call was with. In order: the name in the subject, a company whose name matches it ("Lake Shore Lending" is
     * LakeShore Lending), an email address in the message that belongs to a contact, then a contact named in the notes.
     */
    public function matchPerson(?string $who, string $text, string $html = ''): ?object
    {
        $cols = ['id', 'name', 'organization_id'];
        if ($who) {
            if ($p = DB::table('persons')->where('name', 'like', $who)->orWhere('name', 'like', $who.'%')->first($cols)) {
                return $p;
            }
            $key = self::squash($who);
            if (mb_strlen($key) >= 6) {
                $orgs = DB::table('organizations')->whereRaw("REPLACE(REPLACE(REPLACE(LOWER(name), ' ', ''), '-', ''), '.', '') LIKE ?", ['%'.addcslashes($key, '%_\\').'%'])->limit(2)->pluck('id');
                if ($orgs->count() === 1 && ($p = DB::table('persons')->where('organization_id', $orgs[0])->orderBy('id')->first($cols))) {
                    return $p;
                }
            }
        }
        preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $html.' '.$text, $m);
        foreach (array_unique(array_map('mb_strtolower', $m[0])) as $address) {
            if (preg_match('/blacksync|fathom|fireflies|otter|calendar|noreply|no-reply|google\.com|cal\.com|calendly/i', $address)) {
                continue;
            }
            if ($p = DB::table('persons')->where('emails', 'like', '%"'.addcslashes($address, '%_\\').'"%')->first($cols)) {
                return $p;
            }
        }
        // A full name (two words or more) from the CRM written out in the notes.
        preg_match_all('/\b([A-Z][a-z]+(?:\s+[A-Z][a-z\']+){1,2})\b/', Str::limit($text, 3000, ''), $names);
        foreach (array_unique($names[1]) as $name) {
            $hits = DB::table('persons')->where('name', $name)->limit(2)->get($cols);
            if ($hits->count() === 1) {
                return $hits->first();
            }
        }

        return null;
    }

    protected static function squash(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($value));
    }

    /**
     * The contact a call was booked with in the 12 hours before a recap arrived ("Discovery Call between BlackSync and …" from
     * Cal.com, Calendly or a calendar invite), when the recap itself doesn't say who it was. Nearest booking first.
     */
    public function bookedPerson(Carbon $at): ?object
    {
        $bookings = DB::table('emails')->whereNull('parent_id')->whereBetween('created_at', [$at->copy()->subHours(12), $at])
            ->where(fn ($q) => $q->where('subject', 'like', '%between%and%')->orWhere('subject', 'like', 'Accepted:%')->orWhere('subject', 'like', '%appointment booked%'))
            ->orderByDesc('created_at')->limit(10)->get(['subject', 'name', 'from']);
        foreach ($bookings as $b) {
            if (self::fromNotetaker($b) || self::junk((string) $b->subject)) {
                continue;
            }
            $who = $this->counterpart(preg_replace('/\s*@.*$/', '', (string) $b->subject));
            $p = $who ? DB::table('persons')->where('name', 'like', $who)->orWhere('name', 'like', $who.'%')->first(['id', 'name', 'organization_id']) : null;
            // A booking already matched to a logged call that day is used up.
            if ($p && ! self::query()->whereBetween('schedule_from', [$at->copy()->subDay(), $at->copy()->addDay()])
                ->whereIn('id', DB::table('person_activities')->where('person_id', $p->id)->select('activity_id'))->get()->contains(fn ($a) => self::isSalesCall($a))) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Log every note-taker recap from the inbox on its own, so sales calls show up without anyone clicking. Matched
     * recaps land on the lead; the rest are logged unlinked so nothing is lost. Bookings stay as suggestions until the
     * call happens. Writes call records only: sends nothing, creates no leads. Returns how many were logged.
     */
    public function importRecaps(int $days = 30): int
    {
        $logged = DB::table('activities')->where('additional', 'like', '%"source_email_id":%')->pluck('additional')
            ->map(fn ($a) => (int) (json_decode((string) $a, true)['source_email_id'] ?? 0))->filter()->flip();
        $userId = DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')->where('r.permission_type', 'all')->where('u.status', 1)->orderBy('u.id')->value('u.id');
        if (! $userId) {
            return 0;
        }
        $added = 0;
        DB::table('emails')->whereNull('parent_id')->where('folders', 'like', '%"inbox"%')->where('created_at', '>=', now()->subDays($days))
            ->where(function ($q) {
                foreach (['bubbles', 'fathom', 'fireflies', 'otter', 'tldv', 'tl;dv', 'read.ai', 'gong', 'grain', 'avoma'] as $n) {
                    $q->orWhere('name', 'like', "%{$n}%")->orWhere('from', 'like', "%{$n}%");
                }
            })
            ->orderBy('id')->limit(200)->get(['id', 'subject', 'name', 'from', 'reply', 'reply_to', 'created_at'])
            ->each(function ($e) use ($logged, $userId, &$added) {
                $text = $this->text((string) $e->reply);
                if (isset($logged[$e->id]) || ! self::isRecap($e, $text)) {
                    return;
                }
                $who = $this->counterpart((string) $e->subject);
                $at = Carbon::parse($e->created_at);
                $person = $this->matchPerson($who, $text, (string) $e->reply) ?? $this->bookedPerson($at);
                // A call already logged with this person that day (by hand or from another recap) is the same call.
                if ($person && self::query()->whereBetween('schedule_from', [$at->copy()->subDay(), $at->copy()->addDay()])
                    ->whereIn('id', DB::table('person_activities')->where('person_id', $person->id)->select('activity_id'))->get()->contains(fn ($a) => self::isSalesCall($a))) {
                    return;
                }
                $owner = $this->recipientUser((string) $e->reply_to) ?? $userId;
                $id = $this->create(array_filter([
                    'title' => Str::limit(trim((string) $e->subject), 200, ''), 'notes' => Str::limit($text, 20000, '…'), 'person_id' => $person?->id,
                    'organization_id' => $person?->organization_id, 'recording_url' => $this->recordingLink((string) $e->reply), 'source_email_id' => $e->id,
                    'occurred_at' => $at->toDateTimeString(), 'call_kind' => 'discovery',
                ], fn ($v) => $v !== null && $v !== ''), $owner);
                $extra = json_decode((string) DB::table('activities')->where('id', $id)->value('additional'), true) ?: [];
                DB::table('activities')->where('id', $id)->update(['additional' => json_encode($extra + ['auto_logged' => true])]);
                $added++;
            });

        return $added + $this->relinkUnmatched();
    }

    /** Calls logged from a recap before their contact could be matched: link them once a match turns up. */
    protected function relinkUnmatched(): int
    {
        $linked = 0;
        self::query()->where('additional', 'like', '%"auto_logged"%')->whereNotIn('id', DB::table('person_activities')->select('activity_id'))
            ->orderByDesc('id')->limit(100)->get()->each(function ($a) use (&$linked) {
                $email = DB::table('emails')->where('id', (int) (self::extra($a)['source_email_id'] ?? 0))->first(['id', 'subject', 'reply', 'created_at']);
                if (! $email) {
                    return;
                }
                $person = $this->matchPerson($this->counterpart((string) $email->subject), $this->text((string) $email->reply), (string) $email->reply)
                    ?? $this->bookedPerson(Carbon::parse($email->created_at));
                if (! $person) {
                    return;
                }
                [$orgId, $personId, $dealId] = $this->targets(['person_id' => $person->id]);
                $orgId && DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $orgId, 'activity_id' => $a->id]);
                DB::table('person_activities')->insertOrIgnore(['person_id' => $personId, 'activity_id' => $a->id]);
                $dealId && DB::table('lead_activities')->insertOrIgnore(['lead_id' => $dealId, 'activity_id' => $a->id]);
                $this->attachEmails($email->id, $personId);
                $linked++;
            });

        return $linked;
    }

    /** The CRM user the recap was sent to, when it went to one of them. */
    protected function recipientUser(string $to): ?int
    {
        preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $to, $m);

        return $m[0] ? DB::table('users')->where('status', 1)->whereIn(DB::raw('LOWER(email)'), array_map('mb_strtolower', $m[0]))->value('id') : null;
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
