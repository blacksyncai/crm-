<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Workspace\Jobs\ProcessExternalEvent;
use Webkul\Workspace\Platform\AssetSync;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\LeadFacts;
use Webkul\Workspace\Platform\SyncHealth;
use Webkul\Workspace\Platform\WebsiteForms;
use Webkul\Workspace\Repositories\AcquisitionSourceRepository;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\ExternalEventRepository;
use Webkul\Workspace\Repositories\LeadProfileRepository;
use Webkul\Workspace\Services\WebsiteScanner;

class OperationsController extends Controller
{
    public function sources(AcquisitionSourceRepository $sources)
    {
        return view('workspace::operations.sources', ['sources' => $sources->all()->sortBy('label')]);
    }

    public function saveSource(AcquisitionSourceRepository $sources)
    {
        $data = request()->validate(['id' => 'nullable|integer|exists:workspace_acquisition_sources,id', 'label' => 'required|string|max:120', 'description' => 'nullable|string|max:1000', 'icon' => 'required|in:inbox,phone,mail,calendar,users,plug,globe,tag,plus', 'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'active' => 'required|boolean']);
        if (! empty($data['id'])) {
            $source = $sources->findOrFail($data['id']);
            $source->fill(collect($data)->except('id')->all())->save();
        } else {
            $source = $sources->create($data + ['code' => 'custom_'.Str::lower(Str::random(16))]);
        }
        AttributionService::audit('source.saved', 'acquisition_source', $source->id);

        return back()->with('success', 'Lead source saved.');
    }

    public function profile(int $id, LeadProfileRepository $profiles)
    {
        $org = app(OrganizationRepository::class)->findOrFail($id);
        $this->ensureOwnerVisible($org->user_id);
        $data = request()->validate(['product_interest' => 'nullable|string|max:120', 'lifecycle' => 'required|in:prospect,qualified,customer,nurture,lost,trial,onboarding', 'lead_score' => 'nullable|integer|min:0|max:100',
            'next_action' => 'nullable|string|max:255', 'next_follow_up_at' => 'nullable|date'] + LeadFacts::rules());
        $profile = $profiles->getModel()->newQuery()->firstOrNew(['organization_id' => $id]);
        $main = collect($data)->only(['product_interest', 'lifecycle', 'lead_score', 'next_action', 'next_follow_up_at'])->all();
        $meta = collect($data)->except(array_keys($main))->all();
        $profile->fill($main);
        $profile->data = array_merge($profile->data ?? [], $meta);
        if (! empty($data['website'])) {
            $profile->domain = app(WebsiteScanner::class)->host($data['website']);
        }
        $profile->save();
        if (! empty($data['website'])) {
            app(AssetSync::class)->queue([$id], true);
        }
        AttributionService::audit('qualification.updated', 'organization', $id, ['fields' => array_keys($data)]);

        return back()->with('success', 'Qualification updated.');
    }

    /** Add the website-form emails someone picked as leads. */
    public function importWebsiteForms()
    {
        $data = request()->validate(['email_ids' => 'required|array|min:1|max:200', 'email_ids.*' => 'integer']);
        $result = app(WebsiteForms::class)->import(array_map('intval', $data['email_ids']), [$this->currentUser()->id]);

        return back()->with('success', $result['added'].' website lead'.($result['added'] === 1 ? '' : 's').' added'.($result['skipped'] ? ', '.$result['skipped'].' skipped' : '').($result['failed'] ? ', '.$result['failed'].' need a look (see the log below)' : '').'.');
    }

    public function ingestion(ConnectionRepository $connections)
    {
        return view('workspace::operations.ingestion', ['websiteForms' => rescue(fn () => app(WebsiteForms::class)->backlog([$this->currentUser()->id]), [], true), 'connections' => $connections->getModel()->newQuery()->where('kind', 'ingestion')->get(), 'owners' => DB::table('users')->where('status', 1)->get(['id', 'name']), 'pipelines' => DB::table('lead_pipelines')->get(), 'stages' => DB::table('lead_pipeline_stages')->get(), 'industries' => DB::table('workspace_industries')->orderBy('name')->get(), 'events' => DB::table('workspace_external_events')->join('workspace_connections', 'workspace_connections.id', '=', 'connection_id')->select('workspace_external_events.id', 'connection_id', 'external_id', 'event_type', 'workspace_external_events.status', 'attempts', 'error', 'received_at', 'processed_at', 'organization_id', 'workspace_connections.provider')->latest('workspace_external_events.id')->paginate(30)]);
    }

    public function saveIngestion(ConnectionRepository $connections)
    {
        $data = request()->validate(['id' => 'nullable|integer', 'provider' => 'required|in:website,cal_com', 'label' => 'required|string|max:120', 'owner_id' => 'required|integer|exists:users,id', 'webhook_secret' => 'nullable|string|min:32|max:200', 'pipeline_id' => 'nullable|integer|exists:lead_pipelines,id', 'stage_id' => 'nullable|integer|exists:lead_pipeline_stages,id', 'industry_id' => 'nullable|integer|exists:workspace_industries,id', 'followup_minutes' => 'required|integer|min:0|max:43200', 'enabled' => 'required|boolean', 'assign' => 'nullable|in:owner,round_robin', 'round_robin' => 'nullable|array|max:50', 'round_robin.*' => 'integer|exists:users,id']);
        abort_unless(DB::table('users')->where('id', $data['owner_id'])->where('status', 1)->exists(), 422, 'Choose an active owner.');
        $data['assign'] ??= 'owner';
        $data['round_robin'] = array_values(array_unique(array_map('intval', $data['round_robin'] ?? [])));
        if ($data['assign'] === 'round_robin' && count($data['round_robin']) < 2) {
            throw ValidationException::withMessages(['round_robin' => 'Pick at least two teammates to take turns.']);
        }
        if (! empty($data['stage_id'])) {
            abort_unless(DB::table('lead_pipeline_stages')->where('id', $data['stage_id'])->where('lead_pipeline_id', $data['pipeline_id'] ?? 0)->exists(), 422, 'Stage must belong to selected pipeline.');
        }
        $connection = ! empty($data['id']) ? $connections->getModel()->newQuery()->where('kind', 'ingestion')->findOrFail($data['id']) : $connections->getModel()->newInstance(['kind' => 'ingestion', 'address' => (string) Str::uuid(), 'status' => 'unverified']);
        $connection->provider = $data['provider'];
        $connection->user_id = $data['owner_id'];
        if (! empty($data['webhook_secret'])) {
            $connection->credentials = ['webhook_secret' => $data['webhook_secret']];
        }
        abort_unless(! empty($connection->credentials['webhook_secret']), 422, 'Provide a signing secret at least 32 characters long.');
        $data['enabled'] = (bool) $data['enabled'];
        $connection->data = collect($data)->except(['id', 'provider', 'webhook_secret', 'owner_id'])->all();
        $connection->save();
        AttributionService::audit('ingestion.configured', 'connection', $connection->id);

        return back()->with('success', 'Routing saved. Status becomes Connected only after a verified event processes successfully.');
    }

    public function retryEvent(int $id)
    {
        $event = app(ExternalEventRepository::class)->findOrFail($id);
        abort_if($event->status === 'processed', 422, 'This event has already processed.');
        $event->update(['status' => 'queued', 'error' => null, 'available_at' => now()]);
        ProcessExternalEvent::dispatch($event->id)->afterCommit();
        AttributionService::audit('event.retried', 'external_event', $id);

        return back()->with('success', 'Retry queued.');
    }

    /** One-glance status of every sync. Read-only. */
    public function status(SyncHealth $health)
    {
        $rows = $health->rows();

        return view('workspace::operations.status', ['rows' => collect($rows)->groupBy('group'), 'summary' => $health->summary($rows)]);
    }
}
