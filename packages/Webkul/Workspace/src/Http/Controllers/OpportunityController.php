<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Platform\InboundBoard;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Services\LeadInsights;
use Webkul\Workspace\Services\Presenter;

class OpportunityController extends Controller
{
    /**
     * Cards rendered per pipeline column.
     */
    public const COLUMN_LIMIT = 20;

    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected LeadRepository $leadRepository,
        protected PipelineRepository $pipelineRepository,
        protected UserRepository $userRepository
    ) {}

    /**
     * The pipeline board: one column per stage.
     */
    public function index()
    {
        // "Inbound" in the channel picker means the Inbound board (website leads), with its own short stages.
        $board = InboundBoard::pipeline();
        if (request('channel') === 'inbound' && $board && (int) request('pipeline') !== (int) $board->id) {
            return redirect()->route('admin.workspace.opportunities.index', ['pipeline' => $board->id]);
        }
        $pipeline = $this->pipeline();

        $stages = $pipeline->stages()->orderBy('sort_order')->get();

        // One grouped query for every column's count and totals, instead of three per column.
        $aggregates = $this->filteredQuery($pipeline->id)
            ->leftJoin('lead_pipeline_stages as ws_board_stage', 'ws_board_stage.id', '=', 'leads.lead_pipeline_stage_id')
            ->toBase()
            ->select('leads.lead_pipeline_stage_id')
            ->selectRaw('COUNT(*) as aggregate_count')
            ->selectRaw('COALESCE(SUM(leads.lead_value), 0) as aggregate_value')
            ->selectRaw('COALESCE(SUM(leads.lead_value * COALESCE(workspace_opportunity_profiles.probability, ws_board_stage.probability, 0) / 100), 0) as aggregate_weighted')
            ->groupBy('leads.lead_pipeline_stage_id')
            ->get()
            ->keyBy('lead_pipeline_stage_id');

        $leadsByStage = $stages->mapWithKeys(fn ($stage) => [$stage->id => ($aggregates[$stage->id]->aggregate_count ?? 0) > 0
            ? $this->filteredQuery($pipeline->id)->where('lead_pipeline_stage_id', $stage->id)
                // Newest first: when the deal entered this stage, else when it was created.
                ->orderByRaw('COALESCE((SELECT MAX(h.entered_at) FROM workspace_stage_history h WHERE h.lead_id = leads.id AND h.new_stage_id = leads.lead_pipeline_stage_id), leads.created_at) DESC')
                ->orderByDesc('leads.id')
                ->limit(self::COLUMN_LIMIT)
                ->get()
            : $this->leadRepository->getModel()->newCollection()]);

        // Related records for every card on the board in one pass, instead of once per column.
        $this->leadRepository->getModel()->newCollection($leadsByStage->flatten(1)->all())
            ->load(['attribute_values', 'person.attribute_values', 'person.organization.attribute_values', 'user', 'stage', 'pipeline']);

        $columns = $stages->map(fn ($stage) => [
            'stage' => $stage,
            'count' => (int) ($aggregates[$stage->id]->aggregate_count ?? 0),
            'value' => $aggregates[$stage->id]->aggregate_value ?? 0,
            'weighted' => (float) ($aggregates[$stage->id]->aggregate_weighted ?? 0),
            'leads' => $leadsByStage[$stage->id],
        ]);

        return view('workspace::opportunities.index', array_merge($this->sharedViewData($pipeline), [
            'columns' => $columns,
            'tagsByOrganization' => DB::table('workspace_lead_labels')->whereIn('organization_id', $columns->flatMap(fn ($column) => $column['leads']->map(fn ($lead) => $lead->person?->organization_id))->filter()->unique()->values()->all())->get()->groupBy('organization_id'),
            'totals' => $this->totals($columns),
        ]));
    }

    /**
     * The opportunity list.
     */
    public function list(): View
    {
        $pipeline = $this->pipeline();

        $sorts = [
            'title' => 'leads.title',
            'value' => 'leads.lead_value',
            'close' => 'leads.expected_close_date',
            'created' => 'leads.created_at',
        ];

        $sort = array_key_exists((string) request('sort'), $sorts) ? request('sort') : 'value';

        $direction = request('direction') === 'asc' ? 'asc' : 'desc';

        $query = $this->filteredQuery($pipeline->id);

        if ($stageId = request('stage')) {
            $query->where('lead_pipeline_stage_id', (int) $stageId);
        }

        $summary = [
            'count' => (clone $query)->count(),
            'value' => (clone $query)->sum('lead_value'),
        ];

        $leads = $query->with(['attribute_values', 'person.attribute_values', 'person.organization.attribute_values', 'user', 'stage'])
            ->orderBy($sorts[$sort], $direction)
            ->paginate(50)
            ->withQueryString();

        return view('workspace::opportunities.list', array_merge($this->sharedViewData($pipeline), [
            'leads' => $leads,
            'summary' => $summary,
            'sort' => $sort,
            'direction' => $direction,
        ]));
    }

    /**
     * Move an opportunity to another stage of its pipeline (drag and drop on the board).
     */
    public function updateStage(int $id): JsonResponse
    {
        $this->validate(request(), [
            'lead_pipeline_stage_id' => 'required|integer',
        ]);

        $lead = $this->leadRepository->findOrFail($id);

        $this->ensureOwnerVisible($lead->user_id);

        $stage = $lead->pipeline->stages()
            ->where('id', request()->input('lead_pipeline_stage_id'))
            ->firstOrFail();

        Event::dispatch('lead.update.before', $id);

        $lead = $this->leadRepository->update([
            'entity_type' => 'leads',
            'lead_pipeline_stage_id' => $stage->id,
        ], $id, ['lead_pipeline_stage_id']);

        Event::dispatch('lead.update.after', $lead);

        return response()->json([
            'message' => trans('workspace::app.opportunities.moved', ['stage' => $stage->name]),
            'stage' => $stage->only(['id', 'name', 'code', 'probability']),
        ]);
    }

    /** Move a deal to any stage of any pipeline, from the lead's page. History, audit, follow-ups and move rules all run. */
    public function moveTo(int $id)
    {
        $stageId = (int) request()->validate(['lead_pipeline_stage_id' => 'required|integer'])['lead_pipeline_stage_id'];
        $lead = $this->leadRepository->findOrFail($id);
        $this->ensureOwnerVisible($lead->user_id);
        $stage = DB::table('lead_pipeline_stages as s')->join('lead_pipelines as p', 'p.id', '=', 's.lead_pipeline_id')
            ->where('s.id', $stageId)->first(['s.id', 's.name', 's.lead_pipeline_id', 'p.name as pipeline']) ?? abort(404);
        if ((int) $lead->lead_pipeline_stage_id === (int) $stage->id) {
            return back();
        }
        Event::dispatch('lead.update.before', $id);
        $lead->update(['lead_pipeline_id' => $stage->lead_pipeline_id, 'lead_pipeline_stage_id' => $stage->id]);
        Event::dispatch('lead.update.after', $lead->fresh());

        return back()->with('success', '“'.$lead->title.'” moved to '.$stage->name.' in '.$stage->pipeline.'.');
    }

    /** Inbound board: send a website lead into the main pipeline, or close it. */
    public function inbound(int $id)
    {
        $data = request()->validate(['to' => 'required|in:main,close']);
        $lead = $this->leadRepository->findOrFail($id);
        $this->ensureOwnerVisible($lead->user_id);
        $stage = InboundBoard::graduate($id, $data['to']);
        $message = $data['to'] === 'close' ? 'Closed.' : 'Moved to '.DB::table('lead_pipelines')->where('id', $stage->lead_pipeline_id)->value('name').' · '.$stage->name.'.';

        return request()->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** One time, on request: website leads still untouched in the main pipeline's first stage move onto the Inbound board. */
    public function bringInbound()
    {
        $board = InboundBoard::pipeline() ?? abort(404);
        $stage = InboundBoard::firstStage($board->id);
        $moved = 0;
        foreach (InboundBoard::strays() as $dealId) {
            $lead = $this->leadRepository->find($dealId);
            if (! $lead || (($ids = $this->authorizedUserIds()) !== null && ! in_array($lead->user_id, $ids))) {
                continue;
            }
            Event::dispatch('lead.update.before', $dealId);
            $lead = $this->leadRepository->update(['entity_type' => 'leads', 'lead_pipeline_id' => $board->id, 'lead_pipeline_stage_id' => $stage->id], $dealId, ['lead_pipeline_id', 'lead_pipeline_stage_id']);
            Event::dispatch('lead.update.after', $lead);
            $moved++;
        }

        return redirect()->route('admin.workspace.opportunities.index', ['pipeline' => $board->id])->with('success', $moved.' website '.($moved === 1 ? 'lead' : 'leads').' moved onto the Inbound board.');
    }

    /**
     * The pipeline picked in the request, or the default one.
     */
    protected function pipeline()
    {
        $key = 'workspace.pipeline.'.$this->currentUser()->id;
        if ($id = request('pipeline')) {
            $pipeline = $this->pipelineRepository->findOrFail((int) $id);
            session()->put($key, $pipeline->id);

            return $pipeline;
        }

        if ($id = session($key)) {
            $pipeline = $this->pipelineRepository->getModel()->newQuery()->find($id);
            if ($pipeline) {
                return $pipeline;
            }
            session()->forget($key);
        }

        return $this->pipelineRepository->getDefaultPipeline()
            ?? $this->pipelineRepository->getModel()->newQuery()->firstOrFail();
    }

    /**
     * Leads in a pipeline with the request's filters applied.
     */
    protected function filteredQuery(int $pipelineId): Builder
    {
        $query = $this->leadRepository->getModel()->newQuery()
            ->leftJoin('workspace_opportunity_profiles', 'workspace_opportunity_profiles.lead_id', '=', 'leads.id')
            ->select('leads.*', 'workspace_opportunity_profiles.probability as workspace_probability')
            ->where('leads.lead_pipeline_id', $pipelineId);

        $this->applyOwnerFilter($query, request('owner'));
        app(IndustryRepository::class)->filterRelated($query, 'lead', request('industry'));
        LeadInsights::filterChannel($query, request('channel'), 'deal');

        if ($search = trim((string) request('q'))) {
            $query->where(function ($query) use ($search) {
                $query->where('leads.title', 'like', "%{$search}%")
                    ->orWhereHas('person', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('person.organization', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            });
        }

        $now = now();

        match (request('close')) {
            'this_month' => $query->whereBetween('leads.expected_close_date', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()]),
            'next_month' => $query->whereBetween('leads.expected_close_date', [$now->copy()->addMonthNoOverflow()->startOfMonth(), $now->copy()->addMonthNoOverflow()->endOfMonth()]),
            'this_quarter' => $query->whereBetween('leads.expected_close_date', [$now->copy()->startOfQuarter(), $now->copy()->endOfQuarter()]),
            'this_year' => $query->whereBetween('leads.expected_close_date', [$now->copy()->startOfYear(), $now->copy()->endOfYear()]),
            'overdue' => $query->where('leads.expected_close_date', '<', $now->copy()->startOfDay())
                ->whereHas('stage', fn ($query) => $query->whereNotIn('code', ['won', 'lost'])),
            'none' => $query->whereNull('leads.expected_close_date'),
            default => null,
        };

        return $query;
    }

    /**
     * Board totals across all stages.
     */
    protected function totals($columns): array
    {
        $open = $columns->filter(fn ($column) => ! in_array($column['stage']->code, ['won', 'lost']));

        return [
            'count' => $columns->sum('count'),
            'open_value' => $open->sum('value'),
            'weighted' => $open->sum('weighted'),
            'won_value' => $columns->filter(fn ($column) => $column['stage']->code === 'won')->sum('value'),
        ];
    }

    /**
     * Data both opportunity views need.
     */
    protected function sharedViewData($pipeline): array
    {
        $usersQuery = $this->userRepository->getModel()->newQuery()->where('status', 1)->orderBy('name');

        if (($userIds = $this->authorizedUserIds()) !== null) {
            $usersQuery->whereIn('id', $userIds);
        }

        return [
            'pipeline' => $pipeline,
            'pipelines' => $this->pipelineRepository->getModel()->newQuery()->orderBy('name')->get(),
            'stages' => $pipeline->stages()->orderBy('sort_order')->get(),
            'users' => $usersQuery->get(),
            'filters' => request()->only(['pipeline', 'owner', 'close', 'q', 'stage', 'industry', 'channel']),
            'presenter' => Presenter::class,
        ];
    }
}
