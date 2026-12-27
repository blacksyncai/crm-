<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\DB;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Platform\AttentionMetrics;
use Webkul\Workspace\Platform\SalesSchedule;
use Webkul\Workspace\Tenancy\Tenancy;

class DashboardMetrics
{
    public function data(): array
    {
        $user = auth()->guard('user')->user();
        $ids = bouncer()->getAuthorizedUserIds();
        $leads = fn () => app(LeadRepository::class)->getModel()->newQuery()->when($ids !== null, fn ($query) => $query->whereIn('leads.user_id', $ids));
        $open = $leads()->whereHas('stage', fn ($query) => $query->whereNotIn('code', ['won', 'lost']));
        $won = $leads()->whereHas('stage', fn ($query) => $query->where('code', 'won'));
        $lost = $leads()->whereHas('stage', fn ($query) => $query->where('code', 'lost'))->count();
        $wonCount = (clone $won)->count();
        $organizations = app(OrganizationRepository::class)->getModel()->newQuery()->when($ids !== null, fn ($query) => $query->whereIn('user_id', $ids));
        $pipelines = $leads()->join('lead_pipelines', 'lead_pipelines.id', '=', 'leads.lead_pipeline_id')->groupBy('lead_pipelines.id', 'lead_pipelines.name')->selectRaw('lead_pipelines.id, lead_pipelines.name, count(*) as count, sum(leads.lead_value) as value')->get()->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name, 'count' => (int) $row->count, 'value' => (float) $row->value])->values();
        // Aggregate the visible pipeline history in one pass, including empty months.
        $first = now()->startOfMonth()->subMonths(11);
        $history = $leads()->where('leads.created_at', '>=', $first)
            ->where('leads.created_at', '<', $first->copy()->addYear());
        $months = [];
        for ($i = 0; $i < 12; $i++) {
            $start = $first->copy()->addMonths($i);
            $history->selectRaw(
                "sum(case when leads.created_at >= ? and leads.created_at < ? then leads.lead_value else 0 end) as month_{$i}",
                [$start, $start->copy()->addMonth()]
            );
            $months[] = ['label' => $start->format('M')];
        }
        $totals = $history->toBase()->first();
        foreach (array_keys($months) as $i) {
            $months[$i]['value'] = (float) $totals->{"month_{$i}"};
        }

        $activityStart = now()->startOfDay()->subDays(83);
        $activityCounts = DB::table('activities')->where('created_at', '>=', $activityStart)->when($ids !== null, fn ($query) => $query->whereIn('user_id', $ids))->selectRaw('DATE(created_at) as day, COUNT(*) as total')->groupBy('day')->pluck('total', 'day');
        $activity = collect(range(0, 83))->map(fn ($day) => ['date' => $activityStart->copy()->addDays($day)->toDateString(), 'count' => (int) ($activityCounts[$activityStart->copy()->addDays($day)->toDateString()] ?? 0)])->all();

        return [
            'attention' => app(AttentionMetrics::class)->data($user, $ids),
            'schedule' => app(SalesSchedule::class)->data($ids),
            'calendarUrl' => route('admin.workspace.calendar.index'),
            'activity' => $activity,
            'owner' => $user->name, 'workspace' => app(Tenancy::class)->current()?->name, 'currency' => config('app.currency', 'USD'),
            'leads' => (clone $organizations)->count(),
            'contacts' => app(PersonRepository::class)->getModel()->newQuery()->when($ids !== null, fn ($query) => $query->whereIn('user_id', $ids))->count(),
            'openCount' => (clone $open)->count(), 'openValue' => (float) (clone $open)->sum('lead_value'),
            'wonCount' => $wonCount, 'wonValue' => (float) (clone $won)->sum('lead_value'), 'winRate' => $wonCount + $lost ? round($wonCount * 100 / ($wonCount + $lost), 1) : null,
            'dueTasks' => DB::table('activities')->where('user_id', $user->id)->where('is_done', 0)->whereIn('type', ['call', 'meeting', 'lunch'])->where(fn ($query) => $query->whereNull('schedule_from')->orWhere('schedule_from', '<=', now()->endOfDay()))->count(),
            'pipelines' => $pipelines, 'months' => $months,
            'recent' => (clone $organizations)->with('user')->latest('updated_at')->limit(6)->get()->map(fn ($organization) => ['id' => $organization->id, 'name' => $organization->name, 'owner' => $organization->user?->name ?? '', 'url' => route('admin.workspace.leads.view', $organization->id)])->values(),
            'links' => ['leads' => route('admin.workspace.leads.index'), 'opportunities' => route('admin.workspace.opportunities.index'), 'inbox' => route('admin.workspace.inbox.index'), 'workflows' => route('admin.workspace.platform.index', 'workflow'), 'reports' => route('admin.workspace.reports.index')],
            'updated' => now()->toIso8601String(),
        ];
    }
}
