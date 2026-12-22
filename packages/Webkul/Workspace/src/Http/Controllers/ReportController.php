<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Platform\CallOutcomes;
use Webkul\Workspace\Repositories\LeadStatusRepository;

class ReportController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected LeadRepository $leadRepository,
        protected PipelineRepository $pipelineRepository,
        protected LeadStatusRepository $leadStatusRepository
    ) {}

    /**
     * Sales reports: funnel, outcomes, activity and lead status mix.
     */
    public function index(): View
    {
        $days = in_array((int) request('days'), [7, 30, 90, 365]) ? (int) request('days') : 30;

        $since = now()->subDays($days)->startOfDay();

        $previousSince = $since->copy()->subDays($days);

        $pipeline = request('pipeline')
            ? $this->pipelineRepository->findOrFail((int) request('pipeline'))
            : ($this->pipelineRepository->getDefaultPipeline() ?? $this->pipelineRepository->getModel()->newQuery()->first());

        $userIds = $this->authorizedUserIds();

        $leads = fn () => DB::table('leads')
            ->join('lead_pipeline_stages', 'lead_pipeline_stages.id', '=', 'leads.lead_pipeline_stage_id')
            ->when($pipeline, fn ($query) => $query->where('leads.lead_pipeline_id', $pipeline->id))
            ->when($userIds !== null, fn ($query) => $query->whereIn('leads.user_id', $userIds));

        $closedBetween = function ($from, $to) use ($leads) {
            $won = $leads()->where('lead_pipeline_stages.code', 'won')->whereBetween('leads.closed_at', [$from, $to]);

            $lost = $leads()->where('lead_pipeline_stages.code', 'lost')->whereBetween('leads.closed_at', [$from, $to]);

            $wonCount = (clone $won)->count();

            $lostCount = (clone $lost)->count();

            return [
                'won_count' => $wonCount,
                'won_value' => (float) (clone $won)->sum('leads.lead_value'),
                'lost_count' => $lostCount,
                'win_rate' => ($wonCount + $lostCount) ? round($wonCount * 100 / ($wonCount + $lostCount)) : null,
                'created' => $leads()->whereBetween('leads.created_at', [$from, $to])->count(),
            ];
        };

        $current = $closedBetween($since, now());

        $previous = $closedBetween($previousSince, $since);

        $current['avg_deal'] = $current['won_count'] ? $current['won_value'] / $current['won_count'] : 0;

        $funnel = $pipeline
            ? $pipeline->stages()->orderBy('sort_order')->get()->map(function ($stage) use ($leads) {
                $query = $leads()->where('leads.lead_pipeline_stage_id', $stage->id);

                return [
                    'name' => $stage->name,
                    'code' => $stage->code,
                    'count' => (clone $query)->count(),
                    'value' => (float) (clone $query)->sum('leads.lead_value'),
                ];
            })
            : collect();

        $activityBase = fn () => DB::table('activities')
            ->where('activities.created_at', '>=', $since)
            ->when($userIds !== null, fn ($query) => $query->whereIn('activities.user_id', $userIds));

        $activityByType = $activityBase()
            ->whereNotIn('type', ['system'])
            ->groupBy('type')
            ->selectRaw('type, count(*) as total')
            ->pluck('total', 'type')
            ->all();

        $leaderboard = $activityBase()
            ->join('users', 'users.id', '=', 'activities.user_id')
            ->whereIn('activities.type', ['call', 'meeting', 'note', 'lunch', 'email'])
            ->groupBy('users.id', 'users.name')
            ->selectRaw("users.id, users.name, count(*) as total, sum(case when activities.type = 'call' then 1 else 0 end) as calls, sum(case when activities.type = 'meeting' then 1 else 0 end) as meetings, sum(case when activities.is_done = 1 then 1 else 0 end) as done")
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        $wonByMonth = collect(range(5, 0))->map(function ($monthsAgo) use ($leads) {
            $month = now()->subMonthsNoOverflow($monthsAgo);

            return [
                'label' => $month->format('M'),
                'value' => (float) $leads()
                    ->where('lead_pipeline_stages.code', 'won')
                    ->whereBetween('leads.closed_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
                    ->sum('leads.lead_value'),
            ];
        });

        $statusMix = DB::table('workspace_organization_statuses')
            ->join('organizations', 'organizations.id', '=', 'workspace_organization_statuses.organization_id')
            ->when($userIds !== null, fn ($query) => $query->whereIn('organizations.user_id', $userIds))
            ->groupBy('workspace_organization_statuses.lead_status_id')
            ->selectRaw('workspace_organization_statuses.lead_status_id as status_id, count(*) as total')
            ->pluck('total', 'status_id')
            ->all();

        $lostReasons = $leads()
            ->where('lead_pipeline_stages.code', 'lost')
            ->whereBetween('leads.closed_at', [$since, now()])
            ->whereNotNull('leads.lost_reason')
            ->groupBy('leads.lost_reason')
            ->selectRaw('leads.lost_reason as reason, count(*) as total')
            ->orderByDesc('total')
            ->limit(6)
            ->get();

        $callRows = Communication::query()->where('kind', 'call')->where('created_at', '>=', $since)
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds))->get(['id', 'status', 'data']);
        $callOutcomes = $callRows->map(fn ($call) => CallOutcomes::of($call)['code'] ?? 'none')->countBy()->sortDesc();
        $callStats = ['total' => $callRows->count(), 'reached' => $callOutcomes->only(CallOutcomes::CONTACTED)->sum(),
            'positive' => $callOutcomes->only(['interested', 'meeting_booked', 'qualified', 'closed_won'])->sum(), 'booked' => $callOutcomes->get('meeting_booked', 0), 'unset' => $callOutcomes->get('none', 0)];

        return view('workspace::reports.index', [
            'days' => $days,
            'pipeline' => $pipeline,
            'pipelines' => $this->pipelineRepository->getModel()->newQuery()->orderBy('name')->get(),
            'current' => $current,
            'previous' => $previous,
            'funnel' => $funnel,
            'activityByType' => $activityByType,
            'leaderboard' => $leaderboard,
            'wonByMonth' => $wonByMonth,
            'statusMix' => $statusMix,
            'statuses' => $this->leadStatusRepository->ordered(),
            'lostReasons' => $lostReasons,
            'callOutcomes' => $callOutcomes->except('none'),
            'callStats' => $callStats,
        ]);
    }
}
