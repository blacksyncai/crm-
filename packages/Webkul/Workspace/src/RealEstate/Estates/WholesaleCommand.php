<?php

namespace Webkul\Workspace\RealEstate\Estates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\RealEstate\Wholesaling;

/**
 * The wholesaler's command center: what is due today, which leads to call first and why, the redemption deadlines
 * coming up, and where the pipeline stands. Reads only; every number comes from records in this workspace.
 */
class WholesaleCommand
{
    public static function summary(?array $ownerIds = null, ?Carbon $now = null): ?array
    {
        $pipeline = Wholesaling::pipeline();
        if (! $pipeline) {
            return null;
        }
        $now ??= now();
        $deals = DB::table('leads as l')->join('lead_pipeline_stages as s', 's.id', '=', 'l.lead_pipeline_stage_id')
            ->leftJoin('re_properties as p', 'p.opportunity_id', '=', 'l.id')
            ->leftJoin('persons as pe', 'pe.id', '=', 'l.person_id')
            ->where('l.lead_pipeline_id', $pipeline->id)
            ->when($ownerIds !== null, fn ($q) => $q->whereIn('l.user_id', $ownerIds ?: [0]))
            ->get(['l.id', 'l.title', 'l.user_id', 's.name as stage', 's.code as stage_code', 's.sort_order', 'p.id as property_id', 'p.organization_id', 'p.address_line', 'p.city',
                'p.est_value', 'p.motivation', 'p.owner_names', 'pe.name as contact', 'pe.contact_numbers', 'pe.job_title']);
        $open = $deals->whereNotIn('stage_code', ['won', 'lost'])->values();
        $propertyIds = $open->pluck('property_id')->filter()->all();
        $forfeits = DB::table('re_property_events')->whereIn('property_id', $propertyIds ?: [0])->where('kind', 'tax_forfeiture')->get(['property_id', 'data'])
            ->mapWithKeys(fn ($e) => [$e->property_id => json_decode((string) $e->data, true) ?: []]);
        $dealIds = $open->pluck('id')->all();
        $touches = DB::table('lead_activities as la')->join('activities as a', 'a.id', '=', 'la.activity_id')->whereIn('la.lead_id', $dealIds ?: [0])
            ->whereIn('a.type', ['call', 'note', 'email', 'meeting'])->groupBy('la.lead_id')->pluck(DB::raw('MAX(a.created_at)'), 'la.lead_id');

        $rows = $open->map(function ($d) use ($forfeits, $touches, $now) {
            $estate = $forfeits[$d->property_id] ?? [];
            $deadline = ! empty($estate['redeem_by']) ? Carbon::parse($estate['redeem_by'])->endOfDay() : null;
            $phones = collect(json_decode((string) $d->contact_numbers, true) ?: [])->pluck('value')->filter()->values();
            $owners = json_decode((string) $d->owner_names, true) ?: [];
            $d->days = $deadline ? (int) $now->copy()->startOfDay()->diffInDays($deadline->copy()->startOfDay(), false) : null;
            $d->deadline = $deadline;
            $d->phone = $phones->first();
            $d->heirs = $estate['heirs'] ?? [];
            $d->free_and_clear = ($estate['free_and_clear'] ?? null) === 'yes';
            $d->title_flag = ! empty($estate['decedent']) && $owners && ! EstateFile::namesOverlap($estate['decedent'], implode(' ', $owners));
            $d->last_touch = isset($touches[$d->id]) ? Carbon::parse($touches[$d->id]) : null;
            [$d->score, $d->reasons] = self::priority($d, $estate);

            return $d;
        });

        $tasks = DB::table('activities as a')->join('lead_activities as la', 'la.activity_id', '=', 'a.id')->whereIn('la.lead_id', $dealIds ?: [0])
            ->where('a.is_done', 0)->whereNotNull('a.schedule_from')->where('a.schedule_from', '<=', $now->copy()->endOfDay())
            ->orderBy('a.schedule_from')->limit(15)->get(['a.id', 'a.title', 'a.type', 'a.schedule_from', 'la.lead_id'])
            ->map(function ($t) use ($rows, $now) {
                $deal = $rows->firstWhere('id', $t->lead_id);
                $t->deal = $deal?->title;
                $t->organization_id = $deal?->organization_id;
                $t->overdue = Carbon::parse($t->schedule_from)->lt($now->copy()->startOfDay());

                return $t;
            });

        $withDeadline = $rows->filter(fn ($d) => $d->days !== null && $d->days >= 0);
        $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline->id)->orderBy('sort_order')->get(['id', 'name', 'code'])
            ->map(fn ($s) => ['name' => $s->name, 'count' => $deals->where('stage', $s->name)->count()]);

        return [
            'open' => $rows->count(),
            'value' => (int) $rows->sum(fn ($d) => (int) $d->est_value),
            'never_touched' => $rows->whereNull('last_touch')->count(),
            'no_phone' => $rows->whereNull('phone')->count(),
            'title_flags' => $rows->where('title_flag', true)->count(),
            'free_and_clear' => $rows->where('free_and_clear', true)->count(),
            'next_deadline' => $withDeadline->sortBy('days')->first()?->deadline,
            'deadline_days' => $withDeadline->min('days'),
            'deadline_buckets' => [
                '30 days or less' => $withDeadline->where('days', '<=', 30)->count(),
                '31 to 60 days' => $withDeadline->whereBetween('days', [31, 60])->count(),
                'More than 60 days' => $withDeadline->where('days', '>', 60)->count(),
            ],
            'stages' => $stages,
            'ranked' => $ranked = $rows->sortByDesc('score')->values(),
            'hot' => $ranked->take(12)->values(),
            'tasks' => $tasks,
        ];
    }

    /**
     * Who to call first. Points: a named heir to talk to (25), no mortgage holder on the notice (20), a phone number on
     * file (15), never contacted yet (10), deadline within 60 days (10, 15 within 30), county value (up to 10), the
     * list's own score (up to 10). A title flag costs 10: someone else may own it. Each point shows as a reason.
     */
    public static function priority(object $d, array $estate): array
    {
        $reasons = [];
        $add = function (int $points, string $why) use (&$reasons) {
            $reasons[] = ['points' => $points, 'why' => $why];
        };
        if ($d->heirs) {
            $add(25, 'Heir named');
        }
        if ($d->free_and_clear) {
            $add(20, 'No mortgage listed');
        }
        if ($d->phone) {
            $add(15, 'Has a phone');
        }
        if (! $d->last_touch) {
            $add(10, 'Not contacted yet');
        }
        if ($d->days !== null && $d->days >= 0 && $d->days <= 60) {
            $add($d->days <= 30 ? 15 : 10, $d->days.' days to deadline');
        }
        if ($d->est_value) {
            $add((int) min(10, round($d->est_value / 30000)), 'County value $'.number_format(round($d->est_value / 1000)).'k');
        }
        if (! empty($estate['list_score'])) {
            $add((int) min(10, $estate['list_score']), 'List score '.$estate['list_score']);
        }
        if ($d->title_flag) {
            $add(-10, 'Check title');
        }

        return [array_sum(array_column($reasons, 'points')), $reasons];
    }
}
