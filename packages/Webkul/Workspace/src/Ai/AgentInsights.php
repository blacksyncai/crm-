<?php

namespace Webkul\Workspace\Ai;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Contact\Models\Organization;

/**
 * Jarvis's answers about the data: fixed, read-only queries inside the person's data scope,
 * and a lead's whole history. The AI model only picks the question and words the summary;
 * every number and name comes from the database.
 */
class AgentInsights
{
    public const QUERIES = ['quiet_deals', 'closing_soon', 'overdue', 'new_leads', 'pipeline', 'top_deals', 'won', 'calls'];

    public function __construct(protected Mistral $mistral, protected Assistant $assistant) {}

    /** Picks a question from the wording alone. */
    public static function guess(string $text): ?string
    {
        $t = Str::lower($text);

        return match (true) {
            Str::contains($t, ['quiet', 'went cold', 'gone cold', 'stale', 'stalled', 'no activity', 'not touched', 'untouched', 'neglect']) => 'quiet_deals',
            Str::contains($t, ['closing', 'close date', 'about to close', 'expected to close']) => 'closing_soon',
            Str::contains($t, ['overdue', 'late task', 'past due', 'missed task']) => 'overdue',
            Str::contains($t, ['new leads', 'leads came in', 'leads added', 'new companies', 'leads this week', 'leads today', 'leads this month']) => 'new_leads',
            Str::contains($t, ['pipeline', 'by stage', 'each stage']) => 'pipeline',
            Str::contains($t, ['biggest', 'top deals', 'largest', 'most valuable', 'highest value']) => 'top_deals',
            (bool) preg_match('/\b(won|closed won|wins)\b/', $t) => 'won',
            (bool) preg_match('/\bcalls?\b.*\b(made|logged|this week|today|this month|how many)\b|\bhow many calls\b/', $t) => 'calls',
            default => null,
        };
    }

    /** "this week" = 7 days, "this month" = 30, "today" = 1, "in 3 weeks" = 21, and so on. */
    public static function days(string $text, int $default = 7): int
    {
        $t = Str::lower($text);
        if (preg_match('/(\d{1,3})\s*(day|week|month)s?/', $t, $m)) {
            return max(1, min(365, (int) $m[1] * ['day' => 1, 'week' => 7, 'month' => 30][$m[2]]));
        }

        return match (true) {
            Str::contains($t, ['today', 'yesterday']) => Str::contains($t, 'yesterday') ? 2 : 1,
            Str::contains($t, ['this month', 'last month', 'past month', 'a month']) => 30,
            Str::contains($t, ['this quarter', 'last quarter', '90 days']) => 90,
            Str::contains($t, ['two weeks', 'fortnight']) => 14,
            Str::contains($t, ['this week', 'last week', 'past week', 'a week']) => 7,
            default => $default,
        };
    }

    /** @return array{reply: string, sections: array} */
    public function ask(string $query, int $days, $user, ?array $ownerIds): array
    {
        $owned = fn ($q, string $col = 'leads.user_id') => $q->when($ownerIds !== null, fn ($q) => $q->whereIn($col, $ownerIds));
        $withCompany = fn ($q) => $q->leftJoin('persons as p', 'p.id', '=', 'leads.person_id')->leftJoin('organizations as o', 'o.id', '=', 'p.organization_id');
        $openDeals = fn () => $withCompany($owned(DB::table('leads')->join('lead_pipeline_stages as s', 's.id', '=', 'leads.lead_pipeline_stage_id')->whereNotIn('s.code', ['won', 'lost'])));
        $name = fn ($r) => $r->title.(! empty($r->company) && ! Str::contains(Str::lower($r->title), Str::lower($r->company)) ? ' · '.$r->company : '');
        $money = fn ($v) => (float) $v ? '$'.number_format((float) $v) : null;
        $span = $days === 1 ? 'today' : ($days === 7 ? 'this week' : "in the last {$days} days");
        $dealUrl = fn ($id) => route('admin.leads.view', $id);

        switch ($query) {
            case 'quiet_deals':
                // Last touch: newest activity on the deal or on its contact, or the deal's own last edit.
                $touch = 'GREATEST(COALESCE((SELECT MAX(a.created_at) FROM lead_activities la JOIN activities a ON a.id = la.activity_id WHERE la.lead_id = leads.id AND a.type != "system"), "1970-01-02"),
                    COALESCE((SELECT MAX(a.created_at) FROM person_activities pa JOIN activities a ON a.id = pa.activity_id WHERE pa.person_id = leads.person_id AND a.type != "system"), "1970-01-02"),
                    COALESCE(leads.updated_at, leads.created_at))';
                $since = now()->subDays($days);
                $rows = $openDeals()->whereRaw("{$touch} < ?", [$since])
                    ->orderByDesc('leads.lead_value')->limit(10)
                    ->get(['leads.id', 'leads.title', 'leads.lead_value', 's.name as stage', 'o.name as company', DB::raw("{$touch} as touched")]);
                $total = $openDeals()->whereRaw("{$touch} < ?", [$since])->count();
                $items = $rows->map(fn ($r) => ['title' => $name($r), 'detail' => collect([$r->stage, $money($r->lead_value), 'last touch '.Carbon::parse($r->touched)->diffForHumans()])->filter()->implode(' · '), 'url' => $dealUrl($r->id)])->all();
                $reply = $total ? $this->count($total, 'open deal').' had no activity '.$span.($total > 10 ? '; here are the 10 biggest' : '').'.' : 'Every open deal had activity '.$span.'.';

                return $this->result($reply, 'Quiet deals', $items);

            case 'closing_soon':
                $days = max($days, 14);
                $q = fn () => $openDeals()->whereBetween('leads.expected_close_date', [now()->startOfDay(), now()->addDays($days)->endOfDay()]);
                $rows = $q()->orderBy('leads.expected_close_date')->limit(10)->get(['leads.id', 'leads.title', 'leads.lead_value', 'leads.expected_close_date', 's.name as stage', 'o.name as company']);
                $sum = (float) $q()->sum('leads.lead_value');
                $items = $rows->map(fn ($r) => ['title' => $name($r), 'detail' => collect([$r->stage, $money($r->lead_value), 'closes '.Carbon::parse($r->expected_close_date)->format('D M j')])->filter()->implode(' · '), 'url' => $dealUrl($r->id)])->all();
                $n = $q()->count();
                $reply = $n ? $this->count($n, 'deal').' expected to close in the next '.$days.' days'.($sum ? ', worth '.$money($sum) : '').'.' : 'No open deal has an expected close date in the next '.$days.' days.';

                return $this->result($reply, 'Closing soon', $items);

            case 'overdue':
                $q = fn () => DB::table('activities')->whereIn('type', ['call', 'meeting', 'lunch'])->where('is_done', 0)->where('schedule_from', '<', now())->where('user_id', $user->id);
                $rows = $q()->orderBy('schedule_from')->limit(10)->get(['id', 'title', 'type', 'schedule_from']);
                $items = $rows->map(fn ($r) => ['title' => $r->title ?: ucfirst($r->type), 'detail' => ($r->type === 'lunch' ? 'Task' : ucfirst($r->type)).' · due '.Carbon::parse($r->schedule_from)->diffForHumans(), 'url' => route('admin.workspace.tasks.index')])->all();
                $n = $q()->count();

                return $this->result($n ? 'You have '.$this->count($n, 'overdue task').'.' : 'Nothing overdue. Nice.', 'Overdue', $items);

            case 'new_leads':
                $q = fn () => $owned(Organization::query()->where('created_at', '>=', now()->subDays($days)), 'organizations.user_id');
                $rows = $q()->latest()->limit(10)->get(['id', 'name', 'created_at']);
                $items = $rows->map(fn ($r) => ['title' => $r->name, 'detail' => 'Added '.$r->created_at->diffForHumans(), 'url' => route('admin.workspace.leads.view', $r->id)])->all();
                $n = $q()->count();

                return $this->result($n ? $this->count($n, 'new lead').' '.$span.'.' : 'No new leads '.$span.'.', 'New leads', $items);

            case 'pipeline':
                $rows = $openDeals()->groupBy('s.id', 's.name', 's.sort_order')->orderBy('s.sort_order')
                    ->get(['s.name', DB::raw('COUNT(*) as n'), DB::raw('SUM(leads.lead_value) as total')]);
                $items = $rows->map(fn ($r) => ['title' => $r->name, 'detail' => $this->count((int) $r->n, 'deal').($r->total ? ' · '.$money($r->total) : ''), 'url' => route('admin.workspace.opportunities.index')])->all();
                $n = (int) $rows->sum('n');
                $sum = (float) $rows->sum('total');

                return $this->result($n ? $this->count($n, 'open deal').($sum ? ' worth '.$money($sum) : '').' across '.$this->count($rows->count(), 'stage').'.' : 'There are no open deals yet.', 'Pipeline', $items);

            case 'top_deals':
                $rows = $openDeals()->orderByDesc('leads.lead_value')->limit(5)->get(['leads.id', 'leads.title', 'leads.lead_value', 's.name as stage', 'o.name as company']);
                $items = $rows->map(fn ($r) => ['title' => $name($r), 'detail' => collect([$r->stage, $money($r->lead_value)])->filter()->implode(' · '), 'url' => $dealUrl($r->id)])->all();

                return $this->result($rows->isEmpty() ? 'There are no open deals yet.' : 'Your biggest open deals:', 'Top deals', $items);

            case 'won':
                $q = fn () => $withCompany($owned(DB::table('leads')->join('lead_pipeline_stages as s', 's.id', '=', 'leads.lead_pipeline_stage_id')->where('s.code', 'won')->where('leads.closed_at', '>=', now()->subDays($days))));
                $rows = $q()->orderByDesc('leads.closed_at')->limit(10)->get(['leads.id', 'leads.title', 'leads.lead_value', 'leads.closed_at', 'o.name as company']);
                $items = $rows->map(fn ($r) => ['title' => $name($r), 'detail' => collect([$money($r->lead_value), 'won '.Carbon::parse($r->closed_at)->diffForHumans()])->filter()->implode(' · '), 'url' => $dealUrl($r->id)])->all();
                $n = $q()->count();
                $sum = (float) $q()->sum('leads.lead_value');

                return $this->result($n ? $this->count($n, 'deal').' won in the last '.$days.' days'.($sum ? ', worth '.$money($sum) : '').'.' : 'No deals marked won in the last '.$days.' days.', 'Won', $items);

            case 'calls':
                $q = fn () => $owned(DB::table('activities')->where('type', 'call')->where('is_done', 1)->where('created_at', '>=', now()->subDays($days)), 'activities.user_id');
                $n = $q()->count();
                $ai = rescue(fn () => $owned(DB::table('workspace_communications')->where('kind', 'call'), 'workspace_communications.user_id')->where('created_at', '>=', now()->subDays($days))->count(), 0, false);
                $rows = $q()->latest()->limit(8)->get(['title', 'created_at']);
                $items = $rows->map(fn ($r) => ['title' => $r->title ?: 'Call', 'detail' => Carbon::parse($r->created_at)->diffForHumans(), 'url' => null])->all();

                return $this->result($this->count($n, 'call').' logged '.$span.($ai ? ', plus '.$this->count($ai, 'dialer or AI call') : '').'.', 'Calls', $items);
        }

        return $this->result('I can answer: quiet deals, deals closing soon, overdue tasks, new leads, the pipeline by stage, top deals, deals won, and calls logged.', 'Questions', []);
    }

    /** A lead's whole history: an AI summary over the record, or a plain timeline without the model. */
    public function history(Organization $lead): array
    {
        $timeline = $this->timeline($lead);
        $summary = null;
        if ($this->mistral->configured()) {
            try {
                $data = $this->mistral->json([
                    ['role' => 'system', 'content' => 'You summarize a CRM lead\'s whole history for a salesperson. Answer with JSON only: {"summary": 3-5 sentences: who they are, how the relationship started and developed, where it stands now, and the next sensible step, "milestones": up to 6 strings, each "Mon D, YYYY: what happened", oldest first}. Use only facts in the record; never invent names, numbers or dates.'],
                    ['role' => 'user', 'content' => "CRM record:\n\n".$this->assistant->context($lead)],
                ], ['max_tokens' => 700, 'temperature' => 0.2]);
                $summary = is_string($data['summary'] ?? null) ? trim($data['summary']) : null;
                $milestones = collect(is_array($data['milestones'] ?? null) ? $data['milestones'] : [])->filter(fn ($m) => is_string($m) && trim($m) !== '')->take(6)
                    ->map(fn ($m) => ['title' => Str::limit(trim(Str::after($m, ': ') ?: $m), 160), 'detail' => Str::contains($m, ': ') ? Str::before($m, ': ') : '', 'url' => null])->values()->all();
                if ($milestones) {
                    $timeline = $milestones;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
        $summary ??= $lead->name.': '.$this->count(count($timeline), 'recorded event').'.'.($timeline ? ' Latest: '.$timeline[0]['title'].' ('.$timeline[0]['detail'].').' : ' Nothing logged yet.');

        return ['reply' => $summary, 'sections' => [['key' => 'history', 'title' => 'History of '.$lead->name, 'items' => $timeline]], 'lead_url' => route('admin.workspace.leads.view', $lead->id)];
    }

    protected function timeline(Organization $lead): array
    {
        $people = DB::table('persons')->where('organization_id', $lead->id)->pluck('id')->all() ?: [0];
        $deals = DB::table('leads')->whereIn('person_id', $people)->pluck('id')->all() ?: [0];
        $ids = DB::table('person_activities')->whereIn('person_id', $people)->pluck('activity_id')
            ->merge(DB::table('lead_activities')->whereIn('lead_id', $deals)->pluck('activity_id'))
            ->merge(DB::table('workspace_organization_activities')->where('organization_id', $lead->id)->pluck('activity_id'))->unique()->all();

        return DB::table('activities')->whereIn('id', $ids ?: [0])->where('type', '!=', 'system')->orderByDesc('created_at')->limit(12)
            ->get(['type', 'title', 'comment', 'created_at'])
            ->map(fn ($a) => ['title' => Str::limit(trim(($a->title ?: ucfirst($a->type === 'lunch' ? 'task' : $a->type)).($a->comment ? ': '.preg_replace('/\s+/', ' ', strip_tags($a->comment)) : '')), 160), 'detail' => Carbon::parse($a->created_at)->format('M j, Y'), 'url' => null])
            ->all();
    }

    protected function result(string $reply, string $title, array $items): array
    {
        return ['reply' => $reply, 'sections' => $items ? [['key' => 'data', 'title' => $title, 'items' => $items]] : []];
    }

    protected function count(int $n, string $noun): string
    {
        return $n.' '.Str::plural($noun, $n);
    }
}
