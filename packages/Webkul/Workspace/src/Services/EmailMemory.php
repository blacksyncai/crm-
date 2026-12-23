<?php

namespace Webkul\Workspace\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * What the synced mailboxes say about a lead: every email with its people (by address, company domain or name),
 * the meetings on the calendar with them, and the facts that follow (who reached out first, whether they replied,
 * where it stands). Read-only: nothing here sends or changes mail.
 */
class EmailMemory
{
    /** Subjects that are calendar traffic or robots, not someone writing. */
    protected const NOISE = '/^(accepted|declined|tentative|tentatively accepted|updated invitation|invitation|canceled event|cancelled event|new event|proposed new time|automatic reply|auto(matic)?[- ]reply|out of office|undeliverable|delivery status notification)\b/i';

    protected const INVITE = '/^(invitation|updated invitation|accepted)\b|calendly|discovery call|meeting (booked|scheduled|confirmed)/i';

    protected const PROPOSAL = '/\b(proposal|pricing|quote|contract|agreement|order form|invoice)\b/i';

    /** Calendar events per mailbox owner, decrypted once per request. */
    protected array $events = [];

    /**
     * The email memory for a lead, as seen from these users' mailboxes and calendars.
     *
     * @param  array<int>  $owners
     */
    public function build($organization, array $owners): array
    {
        $organization->loadMissing('persons');
        $persons = $organization->persons;
        $addresses = app(LeadMail::class)->addresses($organization);
        $self = $this->selfAddresses($owners);
        $addresses = array_values(array_diff($addresses, $self));
        $domains = $this->domains($addresses, $self, $organization);
        $names = $persons->pluck('name')->map(fn ($n) => Str::lower(trim((string) $n)))->filter(fn ($n) => str_word_count($n) >= 2)->unique()->values()->all();
        $personIds = $persons->pluck('id')->all();

        $emails = DB::table('emails')->whereNull('parent_id')
            ->whereRaw('LOWER(emails.`from`) NOT LIKE ?', ['%notify@web3forms.com%'])
            // Mailboxes are private: synced mail counts only from the viewer's own; CRM-native mail (in no mailbox) always.
            ->where(fn ($q) => $q->whereExists(fn ($l) => $l->selectRaw('1')->from('workspace_mail_links as ml')->join('workspace_connections as box', 'box.id', '=', 'ml.connection_id')
                ->whereColumn('ml.email_id', 'emails.id')->where('box.kind', 'mailbox')->whereIn('box.user_id', $owners ?: [0]))
                ->orWhereNotExists(fn ($l) => $l->selectRaw('1')->from('workspace_mail_links as any_link')->whereColumn('any_link.email_id', 'emails.id')))
            ->where(function ($q) use ($personIds, $addresses, $domains, $names) {
                $q->whereIn('person_id', $personIds ?: [0]);
                if (! $addresses && ! $domains && ! $names) {
                    return;
                }
                $q->orWhere(function ($q) use ($addresses, $domains, $names) {
                    $q->where(function ($p) use ($addresses, $domains, $names) {
                        $p->whereRaw('1=0');
                        foreach (['from', 'reply_to', 'cc'] as $field) {
                            foreach ($addresses as $address) {
                                $p->orWhereRaw('LOWER(emails.`'.$field.'`) LIKE ?', ['%"'.addcslashes($address, '%_\\').'"%']);
                            }
                            foreach ($domains as $domain) {
                                $p->orWhereRaw('LOWER(emails.`'.$field.'`) LIKE ?', ['%@'.addcslashes($domain, '%_\\').'"%']);
                            }
                        }
                        if ($names) {
                            $p->orWhereIn(DB::raw('LOWER(emails.name)'), $names);
                        }
                    });
                });
            })
            ->orderBy('created_at')->limit(400)
            ->get(['id', 'subject', 'reply', 'from', 'reply_to', 'cc', 'name', 'folders', 'created_at']);

        $names = $persons->flatMap(fn ($p) => collect($p->emails ?? [])->mapWithKeys(fn ($e) => [Str::lower(trim(is_array($e) ? ($e['value'] ?? '') : $e)) => $p->name]))->all();
        $rows = $emails->map(fn ($e) => $this->row($e, $self))->map(fn ($r) => ['who' => $names[Str::lower($r['who'])] ?? $r['who']] + $r)->values();
        $meetings = $this->meetings($owners, array_merge($addresses, array_map(fn ($d) => '@'.$d, $domains)));
        $booked = DB::table('activities')->join('person_activities as pa', 'pa.activity_id', '=', 'activities.id')->whereIn('pa.person_id', $personIds ?: [0])
            ->where('activities.type', 'call')->where(fn ($q) => $q->where('activities.additional', 'like', '%"outcome":"meeting_booked"%')->orWhere('activities.additional', 'like', '%"outcome": "meeting_booked"%'))->orderBy('activities.schedule_from')->value('activities.schedule_from');

        $facts = $this->facts($rows, $meetings, $booked);

        return [
            'organization_id' => $organization->id,
            'facts' => $facts,
            'summary' => $this->summary($organization->name, $facts),
            'timeline' => $rows->reverse()->take(12)->map(fn ($r) => collect($r)->except(['noise', 'invite', 'proposal'])->all())->values()->all(),
            'meetings' => $meetings,
            'matched_by' => array_values(array_filter(['addresses' => $addresses ? count($addresses).' address'.(count($addresses) > 1 ? 'es' : '') : null, 'domains' => $domains ? implode(', ', $domains) : null, 'names' => $names ? count($names).' name'.(count($names) > 1 ? 's' : '') : null])),
            'signature' => $emails->count().':'.($emails->max('id') ?? 0).':'.count($meetings),
            'computed_at' => now()->toIso8601String(),
        ];
    }

    /** The memory, cached on the lead with any AI summary kept while nothing new arrived. */
    public function get($organization, array $owners, bool $save = true): array
    {
        $memory = $this->build($organization, $owners);
        $key = 'email_memory:'.$organization->id.':'.implode('-', $this->ownerKey($owners));
        $old = DB::table('workspace_records')->where('external_key', $key)->first();
        $previous = $old ? (json_decode($old->data, true) ?: []) : [];
        if (($previous['signature'] ?? null) === $memory['signature'] && ! empty($previous['ai_summary'])) {
            $memory['ai_summary'] = $previous['ai_summary'];
        }
        if ($save) {
            $values = ['kind' => 'email_memory', 'organization_id' => $organization->id, 'user_id' => $this->ownerKey($owners)[0] ?? null, 'title' => Str::limit($memory['summary'], 250, ''), 'status' => 'ready', 'data' => json_encode($memory), 'updated_at' => now()];
            $old ? DB::table('workspace_records')->where('id', $old->id)->update($values) : DB::table('workspace_records')->insert($values + ['external_key' => $key, 'created_at' => now()]);
        }

        return $memory;
    }

    public function saveAiSummary($organization, array $owners, string $summary): void
    {
        $key = 'email_memory:'.$organization->id.':'.implode('-', $this->ownerKey($owners));
        $row = DB::table('workspace_records')->where('external_key', $key)->first();
        if ($row) {
            $data = json_decode($row->data, true) ?: [];
            $data['ai_summary'] = $summary;
            DB::table('workspace_records')->where('id', $row->id)->update(['data' => json_encode($data), 'updated_at' => now()]);
        }
    }

    /** Whose mailboxes a viewer may read for a lead: only their own (mailboxes stay private to their owner). */
    public function owners($organization, $viewer): array
    {
        return [(int) $viewer->id];
    }

    protected function ownerKey(array $owners): array
    {
        $owners = array_values(array_unique(array_map('intval', $owners)));
        sort($owners);

        return $owners;
    }

    protected function selfAddresses(array $owners): array
    {
        return DB::table('workspace_connections')->where('kind', 'mailbox')->whereIn('user_id', $owners ?: [0])->pluck('address')
            ->merge(DB::table('users')->whereIn('id', $owners ?: [0])->pluck('email'))
            ->map(fn ($a) => Str::lower(trim((string) $a)))->filter()->unique()->values()->all();
    }

    /** Company domains worth matching on: not webmail, not our own. */
    protected function domains(array $addresses, array $self, $organization): array
    {
        $own = array_map(fn ($a) => Str::after($a, '@'), $self);
        $fromProfile = DB::table('workspace_lead_profiles')->where('organization_id', $organization->id)->value('domain');

        return collect($addresses)->map(fn ($a) => Str::after($a, '@'))->push($fromProfile ? Str::lower(preg_replace('#^(https?://)?(www\.)?#i', '', rtrim($fromProfile, '/'))) : null)
            ->filter(fn ($d) => $d && str_contains($d, '.') && ! in_array($d, NeedsReply::PUBLIC_DOMAINS, true) && ! in_array($d, $own, true))
            ->unique()->take(3)->values()->all();
    }

    protected function row($email, array $self): array
    {
        $from = $this->addresses($email->from);
        $folders = (array) (json_decode((string) $email->folders, true) ?: []);
        $outbound = in_array('sent', array_map('strtolower', $folders), true) || ($from && in_array(Str::lower($from[0]), $self, true));
        $subject = trim((string) $email->subject);
        $to = $this->addresses($email->reply_to);

        return [
            'id' => $email->id,
            'at' => Carbon::parse($email->created_at)->toIso8601String(),
            'direction' => $outbound ? 'out' : 'in',
            'who' => $outbound ? ($to[0] ?? 'them') : (trim((string) $email->name) ?: ($from[0] ?? 'them')),
            'subject' => Str::limit($subject, 140),
            'snippet' => Str::limit(app(NeedsReply::class)->newText($email->reply), 220),
            'noise' => (bool) preg_match(self::NOISE, $subject),
            'invite' => (bool) preg_match(self::INVITE, $subject),
            'proposal' => $outbound && (preg_match(self::PROPOSAL, $subject) || preg_match('/\b(attached|here is|here\'s) (the|our|your) (proposal|pricing|quote|contract|agreement)\b/i', strip_tags((string) $email->reply))),
        ];
    }

    protected function addresses($value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $list = isset($decoded['address']) ? [$decoded['address']] : (array) $decoded;

        return collect($list)->map(fn ($a) => is_array($a) ? ($a['address'] ?? null) : $a)->filter(fn ($a) => is_string($a) && str_contains($a, '@'))->values()->all();
    }

    /** Calendar meetings with any of these people (an entry starting with @ matches a whole domain). */
    protected function meetings(array $owners, array $needles): array
    {
        if (! $needles) {
            return [];
        }
        $found = [];
        foreach ($this->events($owners) as $event) {
            $attendees = collect($event['attendees'] ?? [])->pluck('email')->map(fn ($e) => Str::lower((string) $e))->all();
            $hit = collect($attendees)->contains(fn ($a) => collect($needles)->contains(fn ($n) => str_starts_with($n, '@') ? str_ends_with($a, $n) : $a === $n));
            if ($hit && ($event['status'] ?? '') !== 'cancelled' && ($start = $event['start']['dateTime'] ?? $event['start']['date'] ?? null)) {
                $found[] = ['title' => Str::limit((string) ($event['summary'] ?? 'Meeting'), 120), 'at' => Carbon::parse($start)->toIso8601String(), 'past' => Carbon::parse($start)->isPast()];
            }
        }

        return collect($found)->unique('at')->sortBy('at')->values()->take(20)->all();
    }

    protected function events(array $owners): array
    {
        $key = implode('-', $this->ownerKey($owners));
        if (! isset($this->events[$key])) {
            $this->events[$key] = DB::table('workspace_native_records as r')->join('workspace_connections as c', 'c.id', '=', 'r.connection_id')
                ->where('c.kind', 'calendar')->whereIn('c.user_id', $owners ?: [0])->where('r.kind', 'calendar_event')->orderByDesc('r.fetched_at')->limit(3000)->pluck('r.payload')
                ->map(function ($payload) {
                    try {
                        return json_decode(Crypt::decryptString($payload), true);
                    } catch (Throwable) {
                        return null;
                    }
                })->filter()->values()->all();
        }

        return $this->events[$key];
    }

    protected function facts(Collection $rows, array $meetings, $aiBooked): array
    {
        $real = $rows->where('noise', false);
        $first = $real->first() ?? $rows->first();
        $last = $real->last() ?? $rows->last();
        $replies = $real->where('direction', 'in');
        $firstReply = $replies->first();
        $accepted = $rows->first(fn ($r) => $r['direction'] === 'in' && preg_match('/^accepted\b/i', $r['subject']));
        $invites = $rows->filter(fn ($r) => $r['invite']);
        $proposal = $rows->first(fn ($r) => $r['proposal']);
        $past = collect($meetings)->where('past', true);
        $upcoming = collect($meetings)->where('past', false);
        $lastAt = $last ? Carbon::parse($last['at']) : null;

        return [
            'emails' => $rows->count(),
            'from_them' => $replies->count(),
            'from_us' => $real->where('direction', 'out')->count(),
            'first' => $first ? collect($first)->only(['at', 'direction', 'who', 'subject', 'id'])->all() : null,
            'first_reply' => $replies->isNotEmpty() ? collect($firstReply)->only(['at', 'who', 'subject', 'snippet', 'id'])->all() : null,
            'last' => $last ? collect($last)->only(['at', 'direction', 'who', 'subject', 'id'])->all() : null,
            'quiet_days' => $lastAt ? (int) $lastAt->diffInDays(now()) : null,
            // Their email is the last word (a calendar reply after it does not count as one to answer).
            'waiting_on_us' => $last && $last['direction'] === 'in' && $rows->last()['id'] === $last['id'],
            'accepted_invite' => $accepted ? collect($accepted)->only(['at', 'subject', 'id'])->all() : null,
            'invite' => $invites->isNotEmpty() ? collect($invites->last())->only(['at', 'subject', 'id'])->all() : null,
            'ai_meeting_booked_at' => $aiBooked ? Carbon::parse($aiBooked)->toIso8601String() : null,
            'proposal' => $proposal ? collect($proposal)->only(['at', 'subject', 'id'])->all() : null,
            'meetings_held' => $past->count(),
            'last_meeting' => $past->last(),
            'next_meeting' => $upcoming->first(),
        ];
    }

    protected function day(?string $at): string
    {
        return $at ? Carbon::parse($at)->format(Carbon::parse($at)->isCurrentYear() ? 'M j' : 'M j, Y') : '';
    }

    /** Plain sentences anyone (or Jarvis) can read at a glance. */
    public function summary(string $company, array $f): string
    {
        if (! $f['emails'] && ! $f['meetings_held'] && ! $f['next_meeting']) {
            return 'No emails with '.$company.' in the synced mailboxes yet.';
        }
        $s = [];
        if ($f['first']) {
            $s[] = $f['first']['direction'] === 'out'
                ? 'We reached out first: emailed '.$f['first']['who'].' on '.$this->day($f['first']['at']).' ("'.$f['first']['subject'].'").'
                : $f['first']['who'].' emailed us first on '.$this->day($f['first']['at']).' ("'.$f['first']['subject'].'").';
        }
        if ($f['first'] && $f['first']['direction'] === 'out') {
            $s[] = $f['first_reply'] ? 'They first replied on '.$this->day($f['first_reply']['at']).'.' : 'No reply from them yet.';
        }
        $s[] = $f['emails'].' email'.($f['emails'] === 1 ? '' : 's').' in all ('.$f['from_them'].' from them, '.$f['from_us'].' from us).';
        if ($f['meetings_held']) {
            $s[] = $f['meetings_held'].' meeting'.($f['meetings_held'] > 1 ? 's' : '').' held, the last on '.$this->day($f['last_meeting']['at']).' ("'.$f['last_meeting']['title'].'").';
        }
        if ($f['next_meeting']) {
            $s[] = 'Next meeting: '.$this->day($f['next_meeting']['at']).' ("'.$f['next_meeting']['title'].'").';
        }
        if ($f['proposal']) {
            $s[] = 'Proposal or pricing sent on '.$this->day($f['proposal']['at']).'.';
        }
        if ($f['last']) {
            $s[] = 'Last email '.$this->day($f['last']['at']).($f['last']['direction'] === 'out' ? ' from us' : ' from them').' ("'.$f['last']['subject'].'")'
                .($f['waiting_on_us'] ? ', waiting on our reply.' : ($f['quiet_days'] >= 14 ? ', '.$f['quiet_days'].' days with no reply.' : '.'));
        }

        return implode(' ', $s);
    }

    /** Text for Jarvis: the summary and the recent emails. */
    public function forPrompt(array $memory): string
    {
        $lines = ['Email memory (synced mailboxes): '.($memory['ai_summary'] ?? $memory['summary'])];
        foreach (array_slice($memory['timeline'], 0, 10) as $row) {
            $lines[] = '- '.$this->day($row['at']).' '.($row['direction'] === 'out' ? 'US → '.$row['who'] : $row['who'].' → US').': '.$row['subject'].($row['snippet'] ? ' — '.$row['snippet'] : '');
        }
        foreach (array_slice($memory['meetings'], -5) as $meeting) {
            $lines[] = '- Meeting '.($meeting['past'] ? 'held' : 'scheduled').' '.$this->day($meeting['at']).': '.$meeting['title'];
        }

        return implode("\n", $lines);
    }
}
