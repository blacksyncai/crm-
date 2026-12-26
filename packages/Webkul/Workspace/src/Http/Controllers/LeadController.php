<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Activity\Repositories\FileRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Lead\Repositories\SourceRepository;
use Webkul\Lead\Repositories\TypeRepository;
use Webkul\Workspace\Jobs\ImportBlacksyncCalls;
use Webkul\Workspace\Models\AiBriefProxy;
use Webkul\Workspace\Models\BlacksyncFitProxy;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\BlacksyncCallHistory;
use Webkul\Workspace\Platform\LeadAutofill;
use Webkul\Workspace\Platform\LeadFacts;
use Webkul\Workspace\RealEstate\Estates\EstateFile;
use Webkul\Workspace\Repositories\AcquisitionSourceRepository;
use Webkul\Workspace\Repositories\AttributionRepository;
use Webkul\Workspace\Repositories\CommunicationRepository;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\LeadProfileRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Repositories\MailLinkRepository;
use Webkul\Workspace\Repositories\OpportunityProfileRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Repositories\SmartViewRepository;
use Webkul\Workspace\Services\FileResponse;
use Webkul\Workspace\Services\LeadInsights;
use Webkul\Workspace\Services\LeadMail;
use Webkul\Workspace\Services\Presenter;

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
            ->paginate(max(1, min(100, (int) request('limit', 50) ?: 50)))
            ->withQueryString();

        $ids = $organizations->pluck('id')->all();

        return view('workspace::leads.index', [
            'bulkOwners' => DB::table('users')->where('status', 1)->when($this->authorizedUserIds() !== null, fn ($q) => $q->whereIn('id', $this->authorizedUserIds()))->orderBy('name')->get(['id', 'name']),
            'bulkPipelines' => DB::table('lead_pipelines')->orderBy('name')->get(),
            'acquisitionSources' => app(AcquisitionSourceRepository::class)->all()->sortBy('label'),
            'channelCounts' => DB::table('organizations')->leftJoin('workspace_lead_profiles as cp', 'cp.organization_id', '=', 'organizations.id')
                ->when($this->authorizedUserIds() !== null, fn ($q) => $q->whereIn('organizations.user_id', $this->authorizedUserIds()))
                ->selectRaw("COALESCE(NULLIF(cp.channel, ''), 'unknown') as c, COUNT(*) as n")->groupBy('c')->pluck('n', 'c'),
            'leadProfiles' => app(LeadProfileRepository::class)->getModel()->newQuery()->whereIn('organization_id', $ids)->get()->keyBy('organization_id'),
            'industries' => app(IndustryRepository::class)->all()->sortBy('name'),
            'industryMap' => app(IndustryRepository::class)->companyMap($ids),
            'organizations' => $organizations,
            'statuses' => $this->leadStatusRepository->ordered()->keyBy('id'),
            'statusMap' => $this->leadStatusRepository->statusMap($ids),
            'pipelineStats' => $this->pipelineStats($ids),
            'lastActivity' => $this->lastActivity($ids),
            'filters' => request()->only(['focus', 'match', 'q', 'status', 'owner', 'tag', 'industry', 'channel', 'source', 'acquired_from', 'acquired_to', 'contacted_before', 'followup_before', 'score_min', 'product_interest', 'lifecycle']),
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

        $activityQuery = app(ActivityRepository::class)->getModel()->newQuery()
            ->where(function ($query) use ($personIds, $opportunityIds, $id) {
                $query->whereHas('persons', fn ($query) => $query->whereIn('persons.id', $personIds ?: [0]))
                    ->orWhereHas('leads', fn ($query) => $query->whereIn('leads.id', $opportunityIds ?: [0]))
                    ->orWhereIn('activities.id', DB::table('workspace_organization_activities')->where('organization_id', $id)->select('activity_id'));
            });
        $systemCount = (clone $activityQuery)->where('type', 'system')->count();
        $activities = $activityQuery->when(! request()->boolean('updates'), fn ($q) => $q->where('type', '!=', 'system'))->with('user')->latest()->orderByDesc('id')->limit(200)->get();

        $this->loadActivityLinks($activities);

        $mailContext = app(LeadMail::class);
        $emailCount = $mailContext->query($organization)->count();
        $emails = $mailContext->query($organization)->latest()->limit(100)->get();
        $profileMailLinks = $mailContext->links($emails);
        $activityFiles = app(FileRepository::class)->getModel()->with('activity:id,title,type')->whereHas('activity', function ($query) use ($personIds, $opportunityIds, $id) {
            $query->where(function ($query) use ($personIds, $opportunityIds, $id) {
                $query->whereHas('persons', fn ($q) => $q->whereIn('persons.id', $personIds ?: [0]))->orWhereHas('leads', fn ($q) => $q->whereIn('leads.id', $opportunityIds ?: [0]))->orWhereIn('activities.id', DB::table('workspace_organization_activities')->where('organization_id', $id)->select('activity_id'));
            });
        })->orderByDesc('id')->limit(300)->get();
        // Attachments are listed only from the signed-in user's own mailbox copies.
        $emailFiles = app(MailLinkRepository::class)->getModel()
            ->join('emails as file_email', 'file_email.id', '=', 'workspace_mail_links.email_id')
            ->whereIn('workspace_mail_links.email_id', $mailContext->query($organization)->select('emails.id'))
            ->whereIn('workspace_mail_links.connection_id', DB::table('workspace_connections')->where('kind', 'mailbox')->where('user_id', $this->currentUser()->id)->select('id'))
            ->whereRaw("JSON_LENGTH(JSON_EXTRACT(workspace_mail_links.metadata, '$.attachments')) > 0")
            ->select('workspace_mail_links.*', 'file_email.subject as message_subject', 'file_email.created_at as message_at', 'file_email.name as message_from')->orderByDesc('file_email.created_at')->limit(300)->get();
        $leadDocuments = app(RecordRepository::class)->getModel()->where('kind', 'document')->where('organization_id', $id)->select(['id', 'title', 'created_at', 'user_id'])->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.size')) as file_size")->latest()->get();
        $activities->load('files');

        $showUpdates = request()->boolean('updates');

        $communications = app(CommunicationRepository::class)->getModel()->newQuery()->with('user:id,name')->where('organization_id', $id)->latest()->limit(200)->get();

        $files = $this->profileFiles($id, $leadDocuments, $activityFiles, $emailFiles, $communications);

        $timeline = $activities
            ->filter(fn ($activity) => $activity->is_done || $activity->type === 'note')
            ->filter(fn ($activity) => $showUpdates || $activity->type !== 'system')
            ->map(fn ($activity) => ['kind' => 'activity', 'at' => $activity->created_at, 'record' => $activity])
            ->concat($emails->map(fn ($email) => ['kind' => 'email', 'at' => $email->created_at, 'record' => $email]))
            ->concat($communications->map(fn ($message) => ['kind' => 'communication', 'at' => $message->created_at, 'record' => $message]))
            ->sortByDesc('at')
            ->values();

        $statusId = $this->leadStatusRepository->statusMap([$organization->id])[$organization->id] ?? null;

        // Past BlackSync AI calls to this lead's numbers come in the background, at most every few hours.
        $callHistory = app(BlacksyncCallHistory::class);
        $blacksyncConnected = (bool) $callHistory->connection();
        if ($blacksyncConnected && $organization->persons->isNotEmpty() && ! $callHistory->fresh($id)) {
            ImportBlacksyncCalls::dispatch($id)->afterResponse();
        }

        $emailMemory = rescue(fn () => app(LeadInsights::class)->forViewer($organization, $this->currentUser()), null);

        return view('workspace::leads.view', [
            'estateFile' => rescue(fn () => EstateFile::forOrganization($id), null),
            'emailMemory' => $emailMemory,
            'industries' => app(IndustryRepository::class)->all()->sortBy('name'),
            'industry' => app(IndustryRepository::class)->companyMap([$id])->get($id),
            'leadProfile' => app(LeadProfileRepository::class)->getModel()->newQuery()->where('organization_id', $id)->first(),
            'sourceHistory' => app(AttributionRepository::class)->getModel()->newQuery()->where('organization_id', $id)->latest('id')->limit(30)->get(),
            'acquisitionSources' => app(AcquisitionSourceRepository::class)->all()->keyBy('id'),
            'labels' => DB::table('workspace_lead_labels')->where('organization_id', $id)->pluck('label')->all(),
            'relatedRecords' => app(RecordRepository::class)->getModel()->newQuery()->where('organization_id', $id)->where('kind', '!=', 'document')->latest()->get(),
            'workflows' => app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'workflow')->where('status', 'active')->get(),
            'schemas' => app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'object_schema')->get(),
            'voiceAgents' => app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'voice_agent')->where('status', 'active')->get(),
            'communications' => $communications,
            'blacksyncConnected' => $blacksyncConnected,
            'mailboxes' => app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'mailbox')->where('user_id', $this->currentUser()->id)->get(),
            'opportunityProfiles' => app(OpportunityProfileRepository::class)->getModel()->newQuery()->whereIn('lead_id', $opportunityIds)->get()->keyBy('lead_id'),
            'stageHistory' => DB::table('workspace_stage_history')->whereIn('lead_id', $opportunityIds)->orderByDesc('entered_at')->limit(100)->get(),
            'organization' => $organization,
            'opportunities' => $opportunities,
            'tasks' => $activities->where('is_done', 0)->where('type', '!=', 'note')->sortBy('schedule_from')->values(),
            'timeline' => $timeline,
            'profileMailLinks' => $profileMailLinks, 'files' => $files, 'emails' => $emails, 'emailCount' => $emailCount, 'profileActivities' => $activities,
            'showUpdates' => $showUpdates,
            'systemCount' => $systemCount,
            'statuses' => $this->leadStatusRepository->ordered(),
            'statusId' => $statusId,
            'pipelines' => $this->pipelineRepository->getModel()->newQuery()->with('stages')->get(),
            'brief' => AiBriefProxy::modelClass()::query()->with('generator')->find($organization->id),
            'blacksyncFit' => BlacksyncFitProxy::modelClass()::query()->find($organization->id),
        ]);
    }

    /** Looks up this lead's BlackSync AI call history now, from the Calls tab. */
    /** Fills the lead's empty "About this lead" fields from its calls and company website, now. */
    public function autofill(int $id, LeadAutofill $autofill)
    {
        $organization = $this->organizationRepository->findOrFail($id);
        $this->ensureOwnerVisible($organization->user_id);
        abort_unless(bouncer()->hasPermission('contacts.organizations.edit'), 403);
        $result = $autofill->fill($id, true);
        $labels = collect(LeadFacts::GROUPS)->flatMap(fn ($g) => $g['fields']);
        $message = $result['filled'] ? 'Filled in: '.collect($result['filled'])->map(fn ($f) => $labels[$f] ?? $f)->implode(', ').'.' : ($result['reason'] ?? 'Nothing new found.');

        return request()->expectsJson() ? response()->json(['filled' => $result['filled'], 'message' => $message]) : back()->with('success', $message);
    }

    public function blacksyncCalls(int $id, BlacksyncCallHistory $history)
    {
        $organization = $this->organizationRepository->findOrFail($id);
        $this->ensureOwnerVisible($organization->user_id);
        abort_unless($history->connection(), 422, 'Connect your BlackSync account first: Settings → BlackSync voice platform.');
        try {
            $result = $history->import($id);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'BlackSync could not be reached just now. Try again in a minute.'], 502);
        }
        $message = $result['added'] ? 'Added '.$result['added'].' BlackSync '.Str::plural('call', $result['added']).'.' : ($result['found'] ? 'Every BlackSync call to this lead is already here.' : 'BlackSync has no calls to this lead\'s numbers.');

        return response()->json(['ok' => true, 'added' => $result['added'], 'message' => $message]);
    }

    /**
     * Every file on a lead in one list, newest first: uploaded documents, files on
     * activities, attachments from the user's own synced emails and call recordings.
     */
    protected function profileFiles(int $id, $documents, $activityFiles, $emailFiles, $communications): Collection
    {
        $item = fn (string $name, string $source, ?string $detail, ?int $size, $at, string $url, bool $external = false) => [
            'name' => $name, 'source' => $source, 'detail' => $detail, 'size' => $size, 'at' => $at ? Carbon::parse($at) : null,
            'type' => $source === 'recording' ? 'audio' : $this->fileType($name), 'url' => $url,
            'open' => $external ? $url : (FileResponse::previewable($name) ? $url.(str_contains($url, '?') ? '&' : '?').'inline=1' : null),
        ];

        return collect()
            ->concat($documents->map(fn ($d) => $item($d->title, 'upload', 'Uploaded', (int) $d->file_size ?: null, $d->created_at, route('admin.workspace.documents.download', [$id, $d->id]))))
            ->concat($activityFiles->map(fn ($f) => $item($f->name, 'activity', $f->activity?->title ?: 'Activity', null, $f->created_at, route('admin.workspace.documents.legacy', [$id, $f->id]))))
            ->concat($emailFiles->flatMap(fn ($link) => collect($link->metadata['attachments'] ?? [])->filter(fn ($a) => ! empty($a['id']) && ! empty($a['name']))
                ->map(fn ($a) => $item($a['name'], 'email', $link->message_subject ?: '(No subject)', isset($a['size']) ? (int) $a['size'] : null, $link->message_at, route('admin.workspace.mail.attachment', [$link->id, $a['id']])))))
            ->concat($communications->filter(fn ($c) => $c->kind === 'call' && filter_var($c->data['recording_url'] ?? null, FILTER_VALIDATE_URL) && str_starts_with($c->data['recording_url'], 'https://'))
                ->map(fn ($c) => $item('Call recording · '.$c->created_at?->format('M j, g:ia'), 'recording', ucfirst((string) $c->direction).' call'.(! empty($c->data['duration_seconds']) ? ' · '.gmdate($c->data['duration_seconds'] >= 3600 ? 'G:i:s' : 'i:s', (int) $c->data['duration_seconds']) : ''), null, $c->created_at, $c->data['recording_url'], true)))
            ->sortByDesc(fn ($f) => $f['at']?->timestamp ?? 0)
            ->values();
    }

    protected function fileType(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'pdf' => 'pdf',
            'png', 'jpg', 'jpeg', 'gif', 'webp', 'heic', 'svg' => 'image',
            'doc', 'docx', 'rtf', 'txt', 'odt', 'pages' => 'doc',
            'xls', 'xlsx', 'csv', 'numbers', 'ods' => 'sheet',
            'ppt', 'pptx', 'key', 'odp' => 'slides',
            'mp3', 'wav', 'm4a', 'ogg' => 'audio',
            'mp4', 'mov', 'webm' => 'video',
            'zip', 'rar', '7z' => 'archive',
            default => 'file',
        };
    }

    /**
     * Create a lead: a company, optionally with a first contact and opportunity.
     */
    public function store(): RedirectResponse|JsonResponse
    {
        $data = $this->validate(request(), [
            'name' => 'required|string|max:255|unique:organizations,name',
            'acquisition_source_id' => 'nullable|integer|exists:workspace_acquisition_sources,id',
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
            $sourceCode = ! empty($data['acquisition_source_id']) ? DB::table('workspace_acquisition_sources')->where('id', $data['acquisition_source_id'])->value('code') : 'manual';
            app(AttributionService::class)->touch($organization->id, $sourceCode, 'manual:'.$organization->id, 'lead.created');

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
    public function export()
    {
        $query = $this->filteredQuery();

        return response()->streamDownload(function () use ($query) {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Company', 'Contact', 'Email', 'Phone', 'Industry', 'Original source', 'Acquired at', 'Owner', 'Product interest', 'Lifecycle', 'Next follow-up'], ',', '"', '');
            foreach ($query->reorder()->with(['persons', 'user'])->lazyById(300, 'organizations.id', 'id') as $org) {
                $profile = DB::table('workspace_lead_profiles')->where('organization_id', $org->id)->first();
                $industry = app(IndustryRepository::class)->companyMap([$org->id])->get($org->id)?->name ?? 'Unclassified';
                $source = $profile?->original_source_id ? DB::table('workspace_acquisition_sources')->where('id', $profile->original_source_id)->value('label') : 'Unknown';
                $contacts = $org->persons->isEmpty() ? [null] : $org->persons;
                foreach ($contacts as $person) {
                    $values = [$org->name, $person?->name, Presenter::first($person?->emails), Presenter::first($person?->contact_numbers), $industry, $source, $profile?->acquired_at, $org->user?->name, $profile?->product_interest, $profile?->lifecycle, $profile?->next_follow_up_at];
                    fputcsv($stream, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v, $values), ',', '"', '');
                }
            }fclose($stream);
        }, 'blacksync-leads-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function filteredQuery(): Builder
    {
        $query = $this->organizationRepository->getModel()->newQuery()->select('organizations.*');

        $this->applyOwnerFilter($query, request('owner'));
        app(IndustryRepository::class)->filterCompanies($query, request('industry'));
        LeadInsights::filterChannel($query, request('channel'));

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

        $focus = request('focus');
        if ($focus === 'untouched') {
            $query->where('organizations.created_at', '<=', now()->subDay())
                ->whereNotExists(function ($profile) {
                    $profile->selectRaw('1')->from('workspace_lead_profiles')
                        ->whereColumn('organization_id', 'organizations.id')->whereNotNull('last_contact_at');
                });
        } elseif (in_array($focus, ['due', 'hot'], true)) {
            $query->whereExists(function ($profile) use ($focus) {
                $profile->selectRaw('1')->from('workspace_lead_profiles')->whereColumn('organization_id', 'organizations.id');
                if ($focus === 'due') {
                    $profile->where('next_follow_up_at', '<=', now());
                } else {
                    $profile->where('lead_score', '>=', 80);
                }
            });
        }

        $advanced = request()->validate(['source' => 'nullable|array|max:30', 'source.*' => 'integer|exists:workspace_acquisition_sources,id', 'acquired_from' => 'nullable|date_format:Y-m-d', 'acquired_to' => 'nullable|date_format:Y-m-d', 'contacted_before' => 'nullable|date_format:Y-m-d', 'followup_before' => 'nullable|date_format:Y-m-d', 'score_min' => 'nullable|integer|min:0|max:100', 'product_interest' => 'nullable|string|max:120', 'lifecycle' => 'nullable|string|max:40']);
        if (array_filter($advanced, fn ($v) => $v !== null && $v !== '' && $v !== [])) {
            $query->whereExists(function ($p) use ($advanced) {
                $p->selectRaw('1')->from('workspace_lead_profiles')->whereColumn('organization_id', 'organizations.id');
                $p->where(function ($rules) use ($advanced) {
                    $boolean = request('match') === 'any' ? 'or' : 'and';
                    if (! empty($advanced['source'])) {
                        $rules->whereIn('original_source_id', $advanced['source'], $boolean);
                    }
                    if (! empty($advanced['acquired_from'])) {
                        $rules->where('acquired_at', '>=', $advanced['acquired_from'].' 00:00:00', $boolean);
                    }
                    if (! empty($advanced['acquired_to'])) {
                        $rules->where('acquired_at', '<=', $advanced['acquired_to'].' 23:59:59', $boolean);
                    }
                    if (! empty($advanced['contacted_before'])) {
                        $rules->where('last_contact_at', '<=', $advanced['contacted_before'].' 23:59:59', $boolean);
                    }
                    if (! empty($advanced['followup_before'])) {
                        $rules->where('next_follow_up_at', '<=', $advanced['followup_before'].' 23:59:59', $boolean);
                    }
                    if (isset($advanced['score_min']) && $advanced['score_min'] !== '') {
                        $rules->where('lead_score', '>=', (int) $advanced['score_min'], $boolean);
                    }
                    foreach (['product_interest', 'lifecycle'] as $field) {
                        if (! empty($advanced[$field])) {
                            $rules->where($field, '=', $advanced[$field], $boolean);
                        }
                    }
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
