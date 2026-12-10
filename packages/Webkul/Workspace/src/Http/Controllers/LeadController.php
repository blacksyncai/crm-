<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Lead\Repositories\SourceRepository;
use Webkul\Lead\Repositories\TypeRepository;
use Webkul\Workspace\Models\AiBriefProxy;
use Webkul\Workspace\Models\BlacksyncFitProxy;
use Webkul\Workspace\Repositories\CommunicationRepository;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Repositories\SmartViewRepository;

/**
 * Workspace "leads" are companies: Krayin organizations with their contacts,
 * opportunities and a sales status.
 */
class LeadController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected OrganizationRepository $organizationRepository,
        protected PersonRepository $personRepository,
        protected LeadRepository $leadRepository,
        protected PipelineRepository $pipelineRepository,
        protected SourceRepository $sourceRepository,
        protected TypeRepository $typeRepository,
        protected EmailRepository $emailRepository,
        protected LeadStatusRepository $leadStatusRepository,
        protected SmartViewRepository $smartViewRepository
    ) {}

    /**
     * The lead list.
     */
    public function index(): View
    {
        $sorts = [
            'name' => 'organizations.name',
            'created' => 'organizations.created_at',
            'updated' => 'organizations.updated_at',
        ];

        $sort = array_key_exists((string) request('sort'), $sorts) ? request('sort') : 'updated';

        $direction = request('direction') === 'asc' ? 'asc' : 'desc';

        $organizations = $this->filteredQuery()
            ->with(['persons', 'user'])
            ->orderBy($sorts[$sort], $direction)
            ->paginate((int) request('limit', 50) ?: 50)
            ->withQueryString();

        $ids = $organizations->pluck('id')->all();

        return view('workspace::leads.index', [
            'industries' => app(IndustryRepository::class)->all()->sortBy('name'),
            'industryMap' => app(IndustryRepository::class)->companyMap($ids),
            'organizations' => $organizations,
            'statuses' => $this->leadStatusRepository->ordered()->keyBy('id'),
            'statusMap' => $this->leadStatusRepository->statusMap($ids),
            'pipelineStats' => $this->pipelineStats($ids),
            'lastActivity' => $this->lastActivity($ids),
            'filters' => request()->only(['q', 'status', 'owner', 'tag']),
            'labelOptions' => DB::table('workspace_lead_labels')->whereIn('organization_id', $this->scopeOwned($this->organizationRepository->getModel()->newQuery())->select('id'))->distinct()->orderBy('label')->pluck('label'),
            'tagsByOrganization' => DB::table('workspace_lead_labels')->whereIn('organization_id', $ids)->get()->groupBy('organization_id'),
            'sort' => $sort,
            'direction' => $direction,
            'smartView' => $this->smartViewRepository->findForUser((int) request('view'), $this->currentUser()->id),
        ]);
    }

    /**
     * A lead page: contacts, opportunities, timeline and tasks for one company.
     */
    public function view(int $id): View
    {
        $organization = $this->organizationRepository->with(['persons', 'user'])->findOrFail($id);

        $this->ensureOwnerVisible($organization->user_id);

        $personIds = $organization->persons->pluck('id')->all();

        $opportunities = $this->leadRepository->getModel()->newQuery()
            ->whereIn('person_id', $personIds ?: [0])
            ->with(['stage', 'pipeline', 'user', 'person'])
            ->orderByDesc('created_at')
            ->get();

        $opportunityIds = $opportunities->pluck('id')->all();

        $activities = app(ActivityRepository::class)->getModel()->newQuery()
            ->where(function ($query) use ($personIds, $opportunityIds, $id) {
                $query->whereHas('persons', fn ($query) => $query->whereIn('persons.id', $personIds ?: [0]))
                    ->orWhereHas('leads', fn ($query) => $query->whereIn('leads.id', $opportunityIds ?: [0]))
                    ->orWhereIn('activities.id', DB::table('workspace_organization_activities')->where('organization_id', $id)->select('activity_id'));
            })
            ->with(['user'])
            ->latest()
            ->limit(200)
            ->get();

        $this->loadActivityLinks($activities);

        $emails = $this->emailRepository->getModel()->newQuery()
            ->whereNull('parent_id')
            ->where(function ($query) use ($personIds, $opportunityIds) {
                $query->whereIn('person_id', $personIds ?: [0])->orWhereIn('lead_id', $opportunityIds ?: [0]);
            })
            ->latest()
            ->limit(100)
            ->get();

        $showUpdates = request()->boolean('updates');

        $systemCount = $activities->where('type', 'system')->count();

        $communications = app(CommunicationRepository::class)->getModel()->newQuery()->where('organization_id', $id)->latest()->limit(100)->get();

        $timeline = $activities
            ->filter(fn ($activity) => $activity->is_done || $activity->type === 'note')
            ->filter(fn ($activity) => $showUpdates || $activity->type !== 'system')
            ->map(fn ($activity) => ['kind' => 'activity', 'at' => $activity->created_at, 'record' => $activity])
            ->concat($emails->map(fn ($email) => ['kind' => 'email', 'at' => $email->created_at, 'record' => $email]))
            ->concat($communications->map(fn ($message) => ['kind' => 'communication', 'at' => $message->created_at, 'record' => $message]))
            ->sortByDesc('at')
            ->values();

        $statusId = $this->leadStatusRepository->statusMap([$organization->id])[$organization->id] ?? null;

        return view('workspace::leads.view', [
            'industries' => app(IndustryRepository::class)->all()->sortBy('name'),
            'industry' => app(IndustryRepository::class)->companyMap([$id])->get($id),
            'labels' => DB::table('workspace_lead_labels')->where('organization_id', $id)->pluck('label')->all(),
            'relatedRecords' => app(RecordRepository::class)->getModel()->newQuery()->where('organization_id', $id)->latest()->get(),
            'workflows' => app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'workflow')->where('status', 'active')->get(),
            'schemas' => app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'object_schema')->get(),
            'voiceAgents' => app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'voice_agent')->where('status', 'active')->get(),
            'communications' => $communications,
            'mailboxes' => app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'mailbox')->where('user_id', $this->currentUser()->id)->get(),
            'organization' => $organization,
            'opportunities' => $opportunities,
            'tasks' => $activities->where('is_done', 0)->where('type', '!=', 'note')->sortBy('schedule_from')->values(),
            'timeline' => $timeline,
            'showUpdates' => $showUpdates,
            'systemCount' => $systemCount,
            'statuses' => $this->leadStatusRepository->ordered(),
            'statusId' => $statusId,
            'pipelines' => $this->pipelineRepository->getModel()->newQuery()->with('stages')->get(),
            'brief' => AiBriefProxy::modelClass()::query()->with('generator')->find($organization->id),
            'blacksyncFit' => BlacksyncFitProxy::modelClass()::query()->find($organization->id),
        ]);
    }

    /**
     * Create a lead: a company, optionally with a first contact and opportunity.
     */
    public function store(): RedirectResponse|JsonResponse
    {
        $data = $this->validate(request(), [
            'name' => 'required|string|max:255|unique:organizations,name',
            'status_id' => 'nullable|integer|exists:workspace_lead_statuses,id',
            'contact_name' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'contact_title' => 'nullable|string|max:255',
            'opportunity_title' => 'nullable|string|max:255',
            'opportunity_value' => 'nullable|numeric|min:0',
            'expected_close_date' => 'nullable|date',
        ]);

        $userId = $this->currentUser()->id;

        $organization = DB::transaction(function () use ($data, $userId) {
            Event::dispatch('contacts.organization.create.before');

            $organization = $this->organizationRepository->create([
                'entity_type' => 'organizations',
                'name' => $data['name'],
                'user_id' => $userId,
            ]);

            Event::dispatch('contacts.organization.create.after', $organization);

            $this->leadStatusRepository->assign([$organization->id], $data['status_id'] ?? $this->leadStatusRepository->ordered()->first()?->id);

            $person = null;

            if (! empty($data['contact_name'])) {
                Event::dispatch('contacts.person.create.before');

                $person = $this->personRepository->create([
                    'entity_type' => 'persons',
                    'name' => $data['contact_name'],
                    'job_title' => $data['contact_title'] ?? null,
                    'emails' => ! empty($data['contact_email']) ? [['value' => $data['contact_email'], 'label' => 'work']] : [],
                    'contact_numbers' => ! empty($data['contact_phone']) ? [['value' => $data['contact_phone'], 'label' => 'work']] : [],
                    'organization_id' => $organization->id,
                    'user_id' => $userId,
                ]);

                Event::dispatch('contacts.person.create.after', $person);
            }

            if ($person && ! empty($data['opportunity_title'])) {
                $pipeline = $this->pipelineRepository->getDefaultPipeline()
                    ?? $this->pipelineRepository->getModel()->newQuery()->first();

                $stage = $pipeline?->stages()->orderBy('sort_order')->first();

                $source = $this->sourceRepository->getModel()->newQuery()->first();

                $type = $this->typeRepository->getModel()->newQuery()->first();

                if ($pipeline && $stage && $source && $type) {
                    Event::dispatch('lead.create.before');

                    $lead = $this->leadRepository->create([
                        'entity_type' => 'leads',
                        'title' => $data['opportunity_title'],
                        'lead_value' => $data['opportunity_value'] ?? 0,
                        'expected_close_date' => $data['expected_close_date'] ?? null,
                        'person_id' => $person->id,
                        'user_id' => $userId,
                        'lead_pipeline_id' => $pipeline->id,
                        'lead_pipeline_stage_id' => $stage->id,
                        'lead_source_id' => $source->id,
                        'lead_type_id' => $type->id,
                    ]);

                    Event::dispatch('lead.create.after', $lead);
                }
            }

            return $organization;
        });

        if (request()->wantsJson()) {
            return response()->json([
                'message' => trans('workspace::app.leads.created'),
                'redirect' => route('admin.workspace.leads.view', $organization->id),
            ]);
        }

        session()->flash('success', trans('workspace::app.leads.created'));

        return redirect()->route('admin.workspace.leads.view', $organization->id);
    }

    /**
     * Change one lead's status.
     */
    public function updateStatus(int $id): JsonResponse|RedirectResponse
    {
        $this->validate(request(), [
            'status_id' => 'nullable|integer|exists:workspace_lead_statuses,id',
        ]);

        $organization = $this->organizationRepository->findOrFail($id);

        $this->ensureOwnerVisible($organization->user_id);

        $this->leadStatusRepository->assign([$organization->id], request('status_id') ? (int) request('status_id') : null);

        if (request()->wantsJson()) {
            return response()->json(['message' => trans('workspace::app.leads.status-updated')]);
        }

        session()->flash('success', trans('workspace::app.leads.status-updated'));

        return redirect()->back();
    }

    /**
     * Change the status of several leads, skipping those outside the user's data scope.
     */
    public function massStatus(): JsonResponse|RedirectResponse
    {
        $this->validate(request(), [
            'indices' => 'required|array',
            'indices.*' => 'integer',
            'status_id' => 'nullable|integer|exists:workspace_lead_statuses,id',
        ]);

        $ids = $this->scopeOwned($this->organizationRepository->getModel()->newQuery())
            ->whereIn('id', request('indices'))
            ->pluck('id')
            ->all();

        $this->leadStatusRepository->assign($ids, request('status_id') ? (int) request('status_id') : null);

        $message = trans('workspace::app.leads.mass-status-updated', ['count' => count($ids)]);

        if (request()->wantsJson()) {
            return response()->json(['message' => $message, 'updated' => count($ids)]);
        }

        session()->flash('success', $message);

        return redirect()->back();
    }

    /**
     * Organizations with the request's filters applied.
     */
    protected function filteredQuery(): Builder
    {
        $query = $this->organizationRepository->getModel()->newQuery()->select('organizations.*');

        $this->applyOwnerFilter($query, request('owner'));
        app(IndustryRepository::class)->filterCompanies($query, request('industry'));

        if ($search = trim((string) request('q'))) {
            $query->where(function ($query) use ($search) {
                $query->where('organizations.name', 'like', "%{$search}%")
                    ->orWhereHas('persons', function ($query) use ($search) {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('emails', 'like', "%{$search}%")
                            ->orWhere('contact_numbers', 'like', "%{$search}%");
                    });
            });
        }

        $status = request('status');

        if ($status === 'none') {
            $query->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('workspace_organization_statuses')
                    ->whereColumn('workspace_organization_statuses.organization_id', 'organizations.id');
            });
        } elseif ($status) {
            $statusIds = array_filter(array_map('intval', (array) $status));

            $query->whereExists(function ($query) use ($statusIds) {
                $query->select(DB::raw(1))
                    ->from('workspace_organization_statuses')
                    ->whereColumn('workspace_organization_statuses.organization_id', 'organizations.id')
                    ->whereIn('workspace_organization_statuses.lead_status_id', $statusIds);
            });
        }

        if ($label = trim((string) request('tag'))) {
            $query->whereIn('organizations.id', DB::table('workspace_lead_labels')->where('label', $label)->select('organization_id'));
        }

        return $query;
    }

    /**
     * Open opportunity count and value per organization.
     */
    protected function pipelineStats(array $organizationIds): array
    {
        if (empty($organizationIds)) {
            return [];
        }

        return DB::table('leads')
            ->join('persons', 'persons.id', '=', 'leads.person_id')
            ->join('lead_pipeline_stages', 'lead_pipeline_stages.id', '=', 'leads.lead_pipeline_stage_id')
            ->whereIn('persons.organization_id', $organizationIds)
            ->whereNotIn('lead_pipeline_stages.code', ['won', 'lost'])
            ->groupBy('persons.organization_id')
            ->selectRaw('persons.organization_id as organization_id, count(*) as open_count, coalesce(sum(leads.lead_value), 0) as open_value')
            ->get()
            ->keyBy('organization_id')
            ->all();
    }

    /**
     * Last activity date per organization, through its contacts.
     */
    protected function lastActivity(array $organizationIds): array
    {
        if (empty($organizationIds)) {
            return [];
        }

        return DB::table('activities')
            ->join('person_activities', 'person_activities.activity_id', '=', 'activities.id')
            ->join('persons', 'persons.id', '=', 'person_activities.person_id')
            ->whereIn('persons.organization_id', $organizationIds)
            ->groupBy('persons.organization_id')
            ->selectRaw('persons.organization_id as organization_id, max(activities.created_at) as last_at')
            ->pluck('last_at', 'organization_id')
            ->all();
    }
}
