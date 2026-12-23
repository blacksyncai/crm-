<?php

namespace Webkul\Workspace\Ai;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Contact\Models\Organization;
use Webkul\Workspace\Platform\SalesSchedule;
use Webkul\Workspace\RealEstate\Wholesaling;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\NeedsReply;
use Webkul\Workspace\Services\TaskBoard;

/**
 * The CRM agent: a briefing on what needs attention, email drafts for approval, and
 * task proposals. It reads the CRM and proposes; anything that sends, deletes or
 * spends is left to the person, in the CRM's own screens.
 */
class Agent
{
    /** BlackSync outcomes that mean a person should follow up. */
    public const HOT = ['meeting_booked' => 'booked a meeting', 'interested' => 'was interested', 'callback_requested' => 'asked for a callback', 'follow_up' => 'wants a follow-up', 'send_info' => 'asked for information'];

    public function __construct(protected Mistral $mistral, protected Assistant $assistant) {}

    public function available(): bool
    {
        return $this->mistral->configured();
    }

    /**
     * Everything that needs the person now, newest first in each group, from CRM data only.
     *
     * @return array{summary: string, sections: array<int, array{key: string, title: string, items: array}>, counts: array<string, int>}
     */
    public function briefing($user, ?array $ownerIds): array
    {
        $schedule = app(SalesSchedule::class)->data($ownerIds);
        $sections = array_values(array_filter([
            $this->section('overdue', 'Overdue follow-ups', $this->overdue($user)),
            $this->section('hot', 'Hot AI calls with no next step', $this->hotCalls($ownerIds)),
            $this->section('tasks_today', 'Due today', $this->dueToday($user)),
            $this->section('replies', 'New replies waiting on you', $this->replies($user, $ownerIds)),
            $this->section('today', 'On today', collect($schedule['upcoming'] ?? [])->filter(fn ($m) => ($m['day'] ?? '') === 'Today')->take(5)->map(fn ($m) => ['title' => $m['title'], 'detail' => trim($m['time'].($m['lead'] ? ' · '.$m['lead'] : '')), 'url' => $m['join_url'] ?? $m['lead_url']])->values()->all()),
            $this->section('missed', 'Missed calls to return', collect($schedule['calls']['missed'] ?? [])->map(fn ($c) => ['title' => $c['number'], 'detail' => 'Called '.$c['when'], 'url' => $c['lead_url']])->all()),
            $this->section('untouched', 'New leads nobody has touched', collect($schedule['untouched']['items'] ?? [])->map(fn ($l) => ['title' => $l['name'], 'detail' => 'Added '.$l['age'].($l['owner'] ? ' · '.$l['owner'] : ''), 'url' => $l['url']])->all()),
            $this->section('stale', 'Deals gone quiet (14+ days)', $this->staleDeals($ownerIds)),
            $this->section('motivated', 'Motivated sellers to call', $this->motivatedSellers($ownerIds)),
            $this->section('connections', 'Connections that need you', $this->brokenConnections($user)),
        ]));
        $counts = collect($sections)->mapWithKeys(fn ($s) => [$s['key'] => count($s['items'])])->all();
        if ($this->available()) {
            $sections = array_map(fn ($s) => $this->oneTap($s), $sections);
        }

        return ['summary' => $this->summarize($sections, $user), 'sections' => $sections, 'counts' => $counts];
    }

    /** One-tap follow-ups for a briefing section: each runs as a request to Jarvis, which prepares cards to confirm. */
    protected function oneTap(array $section): array
    {
        $actions = [
            'replies' => [['label' => 'Draft replies', 'prompt' => 'Draft a reply to each new email that is waiting on me (from the last 3 days), using each lead\'s history.']],
            'tasks_today' => [['label' => 'Plan my day', 'prompt' => 'Look at what is due today and my meetings, and give me a plan for today in order, with anything I should prepare.']],
            'overdue' => [['label' => 'Move them to tomorrow', 'prompt' => 'Reschedule my overdue follow-ups to tomorrow.']],
            'hot' => [['label' => 'Follow up on all', 'prompt' => 'For each lead with a hot AI call and no next step, draft a short follow-up email and schedule a call for tomorrow.']],
            'missed' => [['label' => 'Schedule callbacks', 'prompt' => 'Schedule callbacks for tomorrow morning for my missed calls that belong to a lead.']],
            'untouched' => [['label' => 'Draft intro emails', 'prompt' => 'Draft a short intro email for each new lead nobody has touched yet.']],
            'stale' => [['label' => 'Revive the top 3', 'prompt' => 'Find my 3 hottest deals that went quiet, draft a follow-up for each, and set a follow-up task for Friday.']],
        ][$section['key']] ?? [];
        $section['actions'] = $actions;
        foreach ($section['items'] as &$item) {
            if ($section['key'] === 'replies' && ! empty($item['reply_to'])) {
                $item['prompt'] = 'Draft a reply to the latest email from '.$item['title'].', using the lead\'s history.';
                $item['prompt_label'] = 'Draft reply';
            } elseif (in_array($section['key'], ['hot', 'untouched'], true)) {
                $item['prompt'] = 'Draft a follow-up email to '.$item['title'].' and schedule a follow-up call for tomorrow.';
                $item['prompt_label'] = 'Follow up';
            } elseif ($section['key'] === 'stale') {
                $item['prompt'] = 'Look at the deal "'.$item['title'].'", draft a follow-up email for it and set a follow-up task for tomorrow.';
                $item['prompt_label'] = 'Revive';
            }
        }

        return $section;
    }

    protected function section(string $key, string $title, array $items): ?array
    {
        return $items ? ['key' => $key, 'title' => $title, 'items' => array_values($items)] : null;
    }

    /** Open tasks, calls and meetings due today. */
    protected function dueToday($user): array
    {
        return DB::table('activities as a')
            ->leftJoin('workspace_organization_activities as oa', 'oa.activity_id', '=', 'a.id')
            ->leftJoin('organizations as o', 'o.id', '=', 'oa.organization_id')
            ->where('a.user_id', $user->id)->where('a.is_done', 0)->whereIn('a.type', ['call', TaskBoard::TYPE])
            ->whereBetween('a.schedule_from', [now()->startOfDay(), now()->endOfDay()])
            ->orderBy('a.schedule_from')->limit(6)->get(['a.title', 'a.type', 'a.schedule_from', 'o.id as org_id', 'o.name as org'])
            ->map(fn ($r) => ['title' => $r->title ?: ($r->type === 'call' ? 'Call' : 'Task'), 'detail' => Carbon::parse($r->schedule_from)->format('g:i A').($r->org ? ' · '.$r->org : ''), 'url' => $r->org_id ? route('admin.workspace.leads.view', $r->org_id) : route('admin.workspace.tasks.index')])->all();
    }

    /**
     * Conversations from known contacts whose newest message is theirs (last 3 days), as the inbox's
     * "Needs reply" view counts them: no promotions or mailing lists.
     */
    protected function replies($user, ?array $ownerIds): array
    {
        $accounts = DB::table('workspace_connections')->where('user_id', $user->id)->where('kind', 'mailbox')->pluck('id');
        if ($accounts->isEmpty()) {
            return [];
        }
        $heads = DB::query()->fromSub(fn ($q) => $q->from('workspace_mail_links as hl')->join('emails as he', 'he.id', '=', 'hl.email_id')
            ->whereIn('hl.connection_id', $accounts)->where('he.created_at', '>=', now()->subDays(3))
            ->selectRaw("he.id, ROW_NUMBER() OVER (PARTITION BY hl.connection_id, COALESCE(hl.remote_thread_id, CONCAT('#', hl.email_id)) ORDER BY he.created_at DESC, he.id DESC) AS thread_rank"), 'h')
            ->where('thread_rank', 1)->select('id');

        $needsReply = app(NeedsReply::class);
        $query = DB::table('emails as e')->join('persons as p', 'p.id', '=', 'e.person_id')->leftJoin('organizations as o', 'o.id', '=', 'p.organization_id')
            ->leftJoin('workspace_mail_links as ml', 'ml.email_id', '=', 'e.id')->whereIn('e.id', $heads);
        $needsReply->scope($query, DB::table('workspace_connections')->whereIn('id', $accounts)->pluck('address'), 'e', 'ml');

        return $query->when($ownerIds !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('o.user_id', $ownerIds)->orWhereNull('o.id')))
            ->orderByDesc('e.created_at')->limit(12)->get(['e.id', 'e.subject', 'e.reply', 'e.created_at', 'p.name as person', 'o.id as org_id', 'o.name as org'])
            ->reject(fn ($r) => $needsReply->isCloser($r->reply))->take(5)
            ->unique('person')->map(fn ($r) => ['title' => $r->person.($r->org ? ' · '.$r->org : ''), 'detail' => Str::limit($r->subject ?: '(No subject)', 70).' · '.Carbon::parse($r->created_at)->diffForHumans(), 'url' => route('admin.workspace.inbox.index', ['view' => 'needs_reply', 'message' => $r->id]), 'lead_id' => $r->org_id ? (int) $r->org_id : null, 'reply_to' => $r->org])->values()->all();
    }

    protected function overdue($user): array
    {
        return DB::table('activities as a')
            ->leftJoin('workspace_organization_activities as oa', 'oa.activity_id', '=', 'a.id')
            ->leftJoin('organizations as o', 'o.id', '=', 'oa.organization_id')
            ->where('a.user_id', $user->id)->where('a.is_done', 0)->whereIn('a.type', ['call', 'meeting', TaskBoard::TYPE])
            ->whereNotNull('a.schedule_from')->where('a.schedule_from', '<', now()->startOfDay())
            ->orderByDesc('a.schedule_from')->limit(5)->get(['a.id', 'a.title', 'a.schedule_from', 'o.id as org_id', 'o.name as org'])
            ->map(fn ($r) => ['title' => $r->title ?: 'Follow-up', 'detail' => 'Due '.Carbon::parse($r->schedule_from)->diffForHumans().($r->org ? ' · '.$r->org : ''), 'url' => $r->org_id ? route('admin.workspace.leads.view', $r->org_id) : route('admin.workspace.tasks.index')])->all();
    }

    /** BlackSync AI calls from the last 7 days with a buying signal, on leads with no open task. */
    protected function hotCalls(?array $ownerIds): array
    {
        $rows = DB::table('activities as a')
            ->join('workspace_organization_activities as oa', 'oa.activity_id', '=', 'a.id')
            ->join('organizations as o', 'o.id', '=', 'oa.organization_id')
            ->where('a.type', 'call')->where('a.created_at', '>=', now()->subDays(7))
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(a.additional, '$.external_id')) LIKE 'blacksync-call-%'")
            ->whereIn(DB::raw("JSON_UNQUOTE(JSON_EXTRACT(a.additional, '$.outcome'))"), array_keys(self::HOT))
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('o.user_id', $ownerIds))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('workspace_organization_activities as t')->join('activities as ta', 'ta.id', '=', 't.activity_id')
                ->whereColumn('t.organization_id', 'o.id')->where('ta.is_done', 0)->whereIn('ta.type', ['call', 'meeting', TaskBoard::TYPE])->where('ta.created_at', '>', DB::raw('a.created_at')))
            ->orderByDesc('a.created_at')->limit(30)->get(['a.created_at', 'a.additional', 'o.id as org_id', 'o.name as org']);

        return $rows->unique('org_id')->take(5)->map(function ($r) {
            $extra = json_decode((string) $r->additional, true) ?: [];

            return ['title' => $r->org, 'detail' => 'AI call '.Carbon::parse($r->created_at)->diffForHumans().': '.(self::HOT[$extra['outcome'] ?? ''] ?? 'follow up'), 'url' => route('admin.workspace.leads.view', $r->org_id), 'lead_id' => (int) $r->org_id];
        })->values()->all();
    }

    /** Wholesaling: properties scoring 50+ on seller motivation that nobody has turned into a deal yet. */
    protected function motivatedSellers(?array $ownerIds): array
    {
        if (! rescue(fn () => Wholesaling::enabled(), false, false)) {
            return [];
        }

        return DB::table('re_properties')->where('motivation', '>=', 50)->where('is_demo', false)->whereNull('opportunity_id')
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('user_id', $ownerIds ?: [0]))
            ->orderByDesc('motivation')->orderByDesc('updated_at')->limit(5)->get(['id', 'address_line', 'city', 'state', 'motivation', 'list_count'])
            ->map(fn ($p) => ['title' => trim($p->address_line.($p->city ? ', '.$p->city : '')), 'detail' => 'Motivation '.$p->motivation.($p->list_count >= 2 ? ' · on '.$p->list_count.' lists' : ''),
                'url' => route('admin.workspace.real_estate.index', ['property' => $p->id])])->all();
    }

    protected function staleDeals(?array $ownerIds): array
    {
        return DB::table('leads')
            ->join('lead_pipeline_stages as s', 's.id', '=', 'leads.lead_pipeline_stage_id')
            ->leftJoin('persons as p', 'p.id', '=', 'leads.person_id')->leftJoin('organizations as o', 'o.id', '=', 'p.organization_id')
            ->whereNotIn('s.code', ['won', 'lost'])->where('leads.updated_at', '<', now()->subDays(14))
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('leads.user_id', $ownerIds))
            ->orderByDesc('leads.lead_value')->orderBy('leads.updated_at')->limit(5)
            ->get(['leads.id', 'leads.title', 'leads.lead_value', 'leads.updated_at', 's.name as stage', 'o.name as company'])
            ->map(fn ($r) => ['title' => $r->title.($r->company && ! Str::contains(Str::lower($r->title), Str::lower($r->company)) ? ' · '.$r->company : ''), 'detail' => $r->stage.' · quiet '.Carbon::parse($r->updated_at)->diffForHumans(['parts' => 1, 'syntax' => Carbon::DIFF_ABSOLUTE]).((float) $r->lead_value ? ' · $'.number_format((float) $r->lead_value) : ''), 'url' => route('admin.leads.view', $r->id)])->all();
    }

    protected function brokenConnections($user): array
    {
        return DB::table('workspace_connections')->where('user_id', $user->id)->whereIn('status', ['error', 'auth_expired', 'degraded'])->get(['kind', 'provider', 'address', 'data'])
            ->map(function ($c) {
                $data = json_decode((string) $c->data, true) ?: [];

                return ['title' => Str::headline($c->provider.' '.$c->kind), 'detail' => Str::limit((string) ($data['last_error'] ?? 'Needs attention'), 140), 'url' => $c->kind === 'calendar' ? route('admin.workspace.calendar.index') : ($c->kind === 'native' ? route('admin.workspace.native.index') : route('admin.workspace.mailboxes.index'))];
            })->all();
    }

    /** Two or three sentences on where to start. Works without the AI model too. */
    protected function summarize(array $sections, $user): string
    {
        if (! $sections) {
            return 'Nothing needs you right now: no overdue follow-ups, hot calls, missed calls or quiet deals.';
        }
        $words = [
            'overdue' => ['overdue follow-up', 'overdue follow-ups'],
            'tasks_today' => ['task due today', 'tasks due today'],
            'replies' => ['new reply waiting on you', 'new replies waiting on you'],
            'hot' => ['hot AI call with no next step', 'hot AI calls with no next step'],
            'today' => ['thing on today', 'things on today'],
            'missed' => ['missed call to return', 'missed calls to return'],
            'untouched' => ['new lead nobody has touched', 'new leads nobody has touched'],
            'stale' => ['deal gone quiet', 'deals gone quiet'],
            'connections' => ['connection that needs you', 'connections that need you'],
            'motivated' => ['motivated seller to call', 'motivated sellers to call'],
        ];
        $plain = collect($sections)->map(function ($s) use ($words) {
            $n = count($s['items']);

            return $n.' '.($words[$s['key']][$n === 1 ? 0 : 1] ?? Str::lower($s['title']));
        })->all();
        $fallback = 'Here is what needs you: '.(count($plain) > 1 ? implode(', ', array_slice($plain, 0, -1)).' and '.end($plain) : $plain[0]).'.';
        if (! $this->available()) {
            return $fallback;
        }
        try {
            $facts = collect($sections)->map(fn ($s) => $s['title'].":\n".collect($s['items'])->map(fn ($i) => '- '.$i['title'].' ('.$i['detail'].')')->implode("\n"))->implode("\n\n");

            return Str::limit($this->mistral->chat([
                ['role' => 'system', 'content' => 'You are Jarvis, the CRM agent for '.$user->name.'. Today is '.now()->format('l, F j').'. Write a crisp daily brief: one short line opening with "Good '.(now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening')).', '.Str::before($user->name, ' ').'." and the headline, then 2 short sentences on where to start and why, naming the most important records. Use only the facts given. No lists, no markdown.'],
                ['role' => 'user', 'content' => mb_substr($facts, 0, 6000)],
            ], ['max_tokens' => 220, 'temperature' => 0.3]), 600);
        } catch (Throwable) {
            return $fallback;
        }
    }

    /**
     * Works out what a request is asking for.
     *
     * intent: brief | draft_email | action | data | history | answer. For "action", action is one of
     * AgentActions::ACTIONS and values holds what was said; for "data", query is one of AgentInsights::QUERIES.
     *
     * @return array{intent: string, lead: ?string, instruction: string, task_title: ?string, due: ?string, action: ?string, values: array, query: ?string, days: int}
     */
    public function understand(string $text): array
    {
        $lower = Str::lower($text);
        $question = (bool) preg_match('/^\s*(which|what|how many|how much|who|show|list|any|are there|did|do i have|give me)\b/', $lower);
        $data = AgentInsights::guess($text);
        $action = AgentActions::guess($text);
        $guess = match (true) {
            Str::contains($lower, ['email', 'e-mail', 'write to', 'reach out', 'draft']) && ! Str::contains($lower, ['update', 'change', 'new email', 'email to ', 'email is']) => 'draft_email',
            (bool) preg_match('/\b(summari[sz]e|history|timeline|recap|what\'?s happened|what happened with|story so far)\b/', $lower) => 'history',
            $question && $data !== null => 'data',
            $action !== null => 'action',
            Str::contains($lower, ['remind', 'task', 'to-do', 'todo']) => 'action',
            $data !== null => 'data',
            Str::contains($lower, ['attention', 'brief', 'what should', 'what do i', 'today', 'priorit', 'focus', 'catch me up']) => 'brief',
            default => 'answer',
        };
        if ($guess === 'action' && $action === null) {
            $action = 'schedule_follow_up';
        }
        $base = ['intent' => $guess, 'lead' => null, 'instruction' => $text, 'task_title' => self::taskTitle($text), 'due' => self::dueIn($text), 'action' => $action, 'values' => [], 'query' => $data, 'days' => AgentInsights::days($text, $data === 'won' ? 30 : 7)];
        if (! $this->available()) {
            return $base;
        }
        try {
            $ai = $this->mistral->json([
                ['role' => 'system', 'content' => 'You route requests inside a CRM. Today is '.now()->toDateString().' ('.now()->format('l').'). Answer with JSON only:
{"intent": "brief" | "draft_email" | "action" | "data" | "history" | "answer",
 "lead": the existing company or person the request is about, or null,
 "instruction": what an email should say, or the question,
 "action": for intent "action", one of "create_lead", "update_lead", "create_contact", "update_contact", "add_note", "log_call", "create_deal", "update_deal", "schedule_follow_up", else null,
 "values": for intent "action", only what the person actually said, with these keys when present: name, company, contact_name, email, phone, job_title, note, summary, direction ("inbound"|"outbound"), deal_title, value (number), close_date (ISO), stage, status, kind ("task"|"call"|"meeting"), title, date (ISO), time (HH:MM 24h),
 "query": for intent "data", one of "quiet_deals", "closing_soon", "overdue", "new_leads", "pipeline", "top_deals", "won", "calls", else null,
 "days": the period in days for "data" (this week = 7), or null}
"brief" = what needs attention / what to work on. "draft_email" = write an email. "action" = create or change a record, log a call, add a note, schedule a task, call or meeting, or a reminder. "data" = a question about the numbers or lists in the CRM. "history" = summarize a lead or its history. "answer" = anything else.'],
                ['role' => 'user', 'content' => mb_substr($text, 0, 1000)],
            ], ['max_tokens' => 400, 'temperature' => 0]);
        } catch (Throwable) {
            return $base;
        }
        $intent = in_array($ai['intent'] ?? null, ['brief', 'draft_email', 'action', 'data', 'history', 'answer'], true) ? $ai['intent'] : $guess;
        $action = in_array($ai['action'] ?? null, AgentActions::ACTIONS, true) ? $ai['action'] : ($base['action'] ?? 'schedule_follow_up');
        $query = in_array($ai['query'] ?? null, AgentInsights::QUERIES, true) ? $ai['query'] : $data;
        if ($intent === 'data' && $query === null) {
            $intent = 'answer';
        }
        $values = collect(is_array($ai['values'] ?? null) ? $ai['values'] : [])->filter(fn ($v) => is_scalar($v) && trim((string) $v) !== '')->map(fn ($v) => Str::limit(trim((string) $v), 2000, ''))->all();
        $due = self::dueIn($text);
        try {
            $due ??= ! empty($values['date']) ? Carbon::parse($values['date'])->toDateString() : null;
        } catch (Throwable) {
        }
        $days = is_numeric($ai['days'] ?? null) ? max(1, min(365, (int) $ai['days'])) : $base['days'];

        return ['intent' => $intent, 'lead' => is_string($ai['lead'] ?? null) ? Str::limit(trim($ai['lead']), 120, '') : null, 'instruction' => is_string($ai['instruction'] ?? null) ? $ai['instruction'] : $text,
            'task_title' => $values['title'] ?? self::taskTitle($text), 'due' => $due, 'action' => $action, 'values' => $values, 'query' => $query, 'days' => $days];
    }

    /** A due date said in plain words: today, tomorrow, a weekday, next week, in N days, or 2026-05-14. */
    public static function dueIn(string $text): ?string
    {
        $lower = Str::lower($text);
        $today = now()->startOfDay();
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $lower, $m)) {
            try {
                return Carbon::parse($m[1])->toDateString();
            } catch (Throwable) {
            }
        }
        if (preg_match('/\bin (\d{1,2}) days?\b/', $lower, $m)) {
            return $today->copy()->addDays((int) $m[1])->toDateString();
        }
        if (preg_match('/\b(day after tomorrow)\b/', $lower)) {
            return $today->copy()->addDays(2)->toDateString();
        }
        if (preg_match('/\b(tomorrow|tmrw|tmr)\b/', $lower)) {
            return $today->copy()->addDay()->toDateString();
        }
        if (preg_match('/\b(today|tonight|this evening|this afternoon)\b/', $lower)) {
            return $today->toDateString();
        }
        if (preg_match('/\bnext week\b/', $lower)) {
            return $today->copy()->next(Carbon::MONDAY)->toDateString();
        }
        if (preg_match('/\b(?:on |by |this |next )?(monday|tuesday|wednesday|thursday|friday|saturday|sunday)\b/', $lower, $m)) {
            return $today->copy()->next(ucfirst($m[1]))->toDateString();
        }

        return null;
    }

    /** "Remind me tomorrow to call Dana about pricing" becomes "Call Dana about pricing". */
    public static function taskTitle(string $text): string
    {
        $title = trim(preg_replace('/\s+/', ' ', $text));
        $title = preg_replace('/^(please\s+)?(can you\s+)?(remind me|add a task|create a task|make a task|add a reminder|set a reminder|task|reminder|todo|to-do)\b[:,]?\s*/i', '', $title);
        $title = preg_replace('/^(?:(?:on|by|this|next)\s+)?(?:today|tonight|tomorrow|tmrw|day after tomorrow|next week|monday|tuesday|wednesday|thursday|friday|saturday|sunday|in \d{1,2} days?)\s*/i', '', $title);
        $title = preg_replace('/^(to|that i (need to|should)|i need to)\s+/i', '', $title);
        $title = preg_replace('/\s+(?:(?:on|by|this|next)\s+)?(?:today|tonight|tomorrow|tmrw|day after tomorrow|next week|monday|tuesday|wednesday|thursday|friday|saturday|sunday|in \d{1,2} days?)[.!]?$/i', '', $title);
        $title = trim($title, ' .!');

        return Str::limit(Str::ucfirst($title !== '' ? $title : trim($text)), 200, '');
    }

    /** The visible lead whose company or contact name appears in the message, longest name first. */
    public function leadIn(string $text, ?array $ownerIds): ?Organization
    {
        $lower = Str::lower(mb_substr($text, 0, 1000));
        $scoped = fn ($q) => $q->when($ownerIds !== null, fn ($q) => $q->whereIn('organizations.user_id', $ownerIds));
        $named = Organization::query()->where($scoped)
            ->whereRaw('CHAR_LENGTH(name) >= 3')
            ->whereRaw('LOCATE(LOWER(name), ?) > 0', [$lower])
            ->orderByRaw('CHAR_LENGTH(name) DESC')->first();
        $person = DB::table('persons')->whereNotNull('organization_id')
            ->whereRaw('CHAR_LENGTH(name) >= 4')
            ->whereRaw('LOCATE(LOWER(name), ?) > 0', [$lower])
            ->orderByRaw('CHAR_LENGTH(name) DESC')
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('organization_id', Organization::query()->whereIn('user_id', $ownerIds)->select('id')))
            ->first(['organization_id', 'name']);

        // The longest name in the message is the most specific: "Jeff Merrill" over a company called "Jeff".
        if ($person && (! $named || mb_strlen($person->name) > mb_strlen($named->name))) {
            return Organization::find($person->organization_id) ?? $named;
        }

        return $named;
    }

    /** The visible lead a name points at: a company, or a person's company. */
    public function findLead(?string $name, ?array $ownerIds): ?Organization
    {
        $name = trim((string) $name);
        if (mb_strlen($name) < 2) {
            return null;
        }
        $like = '%'.addcslashes($name, '%_\\').'%';
        $scoped = fn ($q) => $q->when($ownerIds !== null, fn ($q) => $q->whereIn('organizations.user_id', $ownerIds));

        return Organization::query()->where($scoped)->where('name', 'like', $like)->orderByRaw('CHAR_LENGTH(name)')->first()
            ?? Organization::query()->where($scoped)->whereIn('id', DB::table('persons')->where('name', 'like', $like)->whereNotNull('organization_id')->select('organization_id'))->first();
    }

    /** A draft email for the person to review; never sent from here. */
    public function draft(Organization $organization, string $instruction, $user): array
    {
        $organization->loadMissing('persons');
        $person = $organization->persons->first(fn ($p) => ! empty($p->emails[0]['value'] ?? null)) ?? $organization->persons->first();
        $draft = $this->assistant->draftEmail($organization, $person, $instruction, $user->name) + [
            'to' => $person?->emails[0]['value'] ?? null,
            'to_name' => $person?->name,
            'lead' => $organization->name,
            'lead_url' => route('admin.workspace.leads.view', $organization->id),
        ];
        // Kept for review in the inbox ("Jarvis drafts"): nothing is sent until the person approves it there.
        $record = app(RecordRepository::class)->getModel()->newQuery()->create([
            'kind' => 'jarvis_draft', 'organization_id' => $organization->id, 'user_id' => $user->id, 'status' => 'pending',
            'title' => Str::limit((string) ($draft['subject'] ?? ''), 250, ''),
            'data' => array_intersect_key($draft, array_flip(['to', 'to_name', 'lead', 'lead_url', 'subject', 'body'])) + ['instruction' => Str::limit($instruction, 500, '')],
        ]);

        return $draft + ['id' => $record->id, 'review_url' => route('admin.workspace.inbox.index', ['view' => 'jarvis', 'draft' => $record->id])];
    }

    /** A short answer about using the CRM, grounded in what needs attention. */
    public function answer(string $text, $user, array $briefing): string
    {
        if (! $this->available()) {
            return 'I can brief you on what needs attention, answer questions like "which deals went quiet this week?", summarize a lead\'s history, and set up changes for you to confirm: new leads, contacts, deals, notes, logged calls and follow-ups.';
        }
        $facts = collect($briefing['sections'])->map(fn ($s) => $s['title'].': '.collect($s['items'])->pluck('title')->implode('; '))->implode("\n");

        return $this->mistral->chat([
            ['role' => 'system', 'content' => 'You are the agent inside '.$user->name.'\'s CRM (BlackSync CRM). You can brief them on what needs attention, draft emails for their approval (never send), answer questions about deals, tasks, leads and calls, summarize a lead\'s history, and propose changes (create or update leads, contacts, deals and notes, log calls, schedule follow-ups) that they confirm before anything is saved. You cannot browse the web, send messages, delete records or spend money; say so plainly if asked, and point to where in the CRM they can do it. Be brief: at most 4 sentences, no markdown headings. What needs attention now:'."\n".$facts],
            ['role' => 'user', 'content' => mb_substr($text, 0, 2000)],
        ], ['max_tokens' => 350]);
    }
}
