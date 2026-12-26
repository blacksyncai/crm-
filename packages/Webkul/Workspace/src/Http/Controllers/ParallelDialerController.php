<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Lead\Repositories\StageRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Jobs\ImportDialerCsv;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Repositories\SmartViewRepository;
use Webkul\Workspace\Services\DialerCsv;
use Webkul\Workspace\Services\ParallelDialer;

class ParallelDialerController extends Controller
{
    public function __construct(protected ParallelDialer $dialer, protected RecordRepository $records) {}

    private function permit(): void
    {
        abort_unless(bouncer()->hasPermission('workspace.edit'), 403);
    }

    public function index()
    {
        $this->permit();
        $user = $this->currentUser();
        $views = app(SmartViewRepository::class)->getModel()->where('user_id', $user->id)->where('entity', 'opportunities')->orderBy('name')->get();
        if (request('view')) {
            $saved = $views->firstWhere('id', (int) request('view'));
            abort_unless($saved, 404);
            request()->merge(collect($saved->filters ?? [])->only(['pipeline', 'stage', 'owner', 'q', 'industry', 'close'])->all());
        }
        request()->validate(['industry' => 'nullable|string|max:30', 'close' => 'nullable|in:this_month,next_month,this_quarter,this_year,overdue,none', 'source' => 'nullable|in:choose,crm,csv,import', 'pipeline' => 'nullable|integer|exists:lead_pipelines,id', 'stage' => 'nullable|integer', 'owner' => 'nullable|string|max:30', 'q' => 'nullable|string|max:200', 'import' => 'nullable|integer']);
        $source = request('source') ?: (request()->hasAny(['pipeline', 'view']) ? 'crm' : 'choose');
        $owners = $this->dialer->owners($user);
        $pipelines = app(PipelineRepository::class)->with('stages')->all();
        $import = null;
        if ($source === 'import') {
            $import = $this->importRecord((int) request('import'));
            abort_unless($import->status === 'completed', 422, 'This import is still processing. Open its progress page first.');
            request()->merge(['pipeline' => $import->data['pipeline_id']]);
        }
        $intelligent = request()->boolean('intelligent');
        $pipeline = (int) (request('pipeline') ?: $pipelines->first()?->id);
        $stages = $pipelines->firstWhere('id', $pipeline)?->stages->whereNotIn('code', ['won', 'lost']) ?? collect();
        if (request('stage')) {
            abort_unless($stages->contains('id', (int) request('stage')), 422, 'Choose a stage in the selected pipeline.');
        }
        $query = app(LeadRepository::class)->getModel()->with(['person.organization', 'stage'])->when(! $intelligent, fn ($q) => $q->where('lead_pipeline_id', $pipeline))->whereHas('stage', fn ($q) => $q->whereNotIn('code', ['won', 'lost']))->whereHas('person.organization', fn ($q) => $owners === null ? $q : $q->whereIn('user_id', $owners))->whereHas('person', fn ($q) => $q->whereNotNull('contact_numbers')->whereRaw('JSON_LENGTH(contact_numbers)>0'));
        if ($intelligent) {
            abort_unless(request()->filled('definition') && $source === 'crm', 422);
            $ids = app(IntelligentListController::class)->callableIds();
            $query->whereHas('person', fn ($q) => $q->whereIn('organization_id', $ids));
        }
        $this->applyOwnerFilter($query, request('owner'));
        app(IndustryRepository::class)->filterRelated($query, 'lead', request('industry'));
        $now = now();
        match (request('close')) {
            'this_month' => $query->whereBetween('expected_close_date', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()]),
            'next_month' => $query->whereBetween('expected_close_date', [$now->copy()->addMonthNoOverflow()->startOfMonth(), $now->copy()->addMonthNoOverflow()->endOfMonth()]),
            'this_quarter' => $query->whereBetween('expected_close_date', [$now->copy()->startOfQuarter(), $now->copy()->endOfQuarter()]),
            'this_year' => $query->whereBetween('expected_close_date', [$now->copy()->startOfYear(), $now->copy()->endOfYear()]),
            'overdue' => $query->where('expected_close_date', '<', $now->copy()->startOfDay()),
            'none' => $query->whereNull('expected_close_date'), default => null,
        };
        if (request('stage')) {
            $query->where('lead_pipeline_stage_id', (int) request('stage'));
        }
        if (request('q')) {
            $term = '%'.addcslashes(request('q'), '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)->orWhereHas('person', fn ($p) => $p->where('name', 'like', $term)->orWhereHas('organization', fn ($o) => $o->where('name', 'like', $term))));
        }
        if ($import) {
            $query->whereIn('id', $import->data['lead_ids'] ?? []);
        }
        if (in_array($source, ['choose', 'csv'])) {
            $query->whereRaw('1=0');
        }
        $leadPage = $query->orderBy('id')->paginate(50)->withQueryString();
        $leads = $leadPage->getCollection()->filter(fn ($lead) => $this->dialer->phone($lead->person));
        $users = app(UserRepository::class)->getModel()->where('status', 1)->when($owners !== null, fn ($q) => $q->whereIn('id', $owners))->orderBy('name')->get();
        $preferredNumbers = $import?->data['target_numbers'] ?? [];
        $active = $this->records->getModel()->where('kind', 'parallel_call')->where('user_id', $user->id)->whereIn('status', ['ready', 'submitting', 'unconfirmed', 'ringing', 'connected', 'stopping'])->latest('id')->first();
        $recentImports = $this->records->getModel()->where('kind', 'dialer_import')->where('user_id', $user->id)->select('id', 'title', 'status', 'created_at')->latest()->limit(5)->get();

        return view('workspace::phone.parallel', compact('leads', 'leadPage', 'pipelines', 'pipeline', 'stages', 'source', 'views', 'active', 'recentImports', 'preferredNumbers', 'users'));
    }

    public function savePond()
    {
        $this->permit();
        $data = request()->validate(['industry' => 'nullable|string|max:30', 'close' => 'nullable|in:this_month,next_month,this_quarter,this_year,overdue,none', 'name' => 'required|string|max:100', 'pipeline' => 'required|integer|exists:lead_pipelines,id', 'stage' => 'nullable|integer', 'owner' => 'nullable|string|max:30', 'q' => 'nullable|string|max:200']);
        if (! empty($data['stage'])) {
            app(DialerCsv::class)->stage($data['pipeline'], $data['stage']);
        }
        $view = app(SmartViewRepository::class)->create(['name' => $data['name'], 'entity' => 'opportunities', 'user_id' => $this->currentUser()->id, 'filters' => collect($data)->except('name')->filter(fn ($v) => $v !== null && $v !== '')->all(), 'is_pinned' => true]);

        return redirect()->route('admin.workspace.parallel.index', ['source' => 'crm', 'view' => $view->id]);
    }

    private function importRecord(int $id)
    {
        $this->permit();

        return $this->records->getModel()->where('kind', 'dialer_import')->where('user_id', $this->currentUser()->id)->findOrFail($id);
    }

    public function csvPreview(DialerCsv $csv)
    {
        $this->permit();
        $data = request()->validate(['csv' => 'required|file|max:5120|mimes:csv,txt', 'pipeline' => 'required|integer', 'stage' => 'required|integer']);
        $record = $csv->preview($data['csv'], (int) $data['pipeline'], (int) $data['stage'], $this->currentUser());

        return redirect()->route('admin.workspace.parallel.csv.preview', ['id' => $record->id]);
    }

    public function csvShow(int $id)
    {
        $record = $this->importRecord($id);
        $rows = isset($record->data['rows']) ? array_slice(json_decode(Crypt::decryptString($record->data['rows']), true), 0, 20) : [];

        $pipelineLabel = app(PipelineRepository::class)->find($record->data['pipeline_id'])?->name ?? 'Pipeline unavailable';
        $stageLabel = app(StageRepository::class)->find($record->data['stage_id'])?->name ?? 'Stage unavailable';

        return view('workspace::phone.csv-preview', compact('record', 'rows', 'pipelineLabel', 'stageLabel'));
    }

    public function csvCommit(int $id)
    {
        $record = $this->importRecord($id);
        DB::transaction(function () use ($record) {
            $locked = $this->records->getModel()->lockForUpdate()->findOrFail($record->id);
            if (! in_array($locked->status, ['preview', 'error'])) {
                return;
            }
            abort_unless(($locked->data['expires_at'] ?? 0) > time(), 422, 'This preview expired. Upload the file again.');
            app(DialerCsv::class)->stage($locked->data['pipeline_id'], $locked->data['stage_id']);
            $locked->update(['status' => 'queued']);
            ImportDialerCsv::dispatch($locked->id)->afterCommit();
        });

        return redirect()->route('admin.workspace.parallel.csv.preview', $id);
    }

    public function csvProgress(int $id)
    {
        $record = $this->importRecord($id);
        $data = $record->data;

        return response()->json(['status' => $record->status, 'processed' => $data['processed'], 'total' => $data['valid'], 'created' => $data['created'], 'reused' => $data['reused'], 'skipped' => $data['skipped'], 'url' => route('admin.workspace.parallel.index', ['source' => 'import', 'import' => $id, 'pipeline' => $data['pipeline_id']])]);
    }

    public function csvTemplate()
    {
        $this->permit();

        return response("company,contact_name,email,phone,notes\r\n", 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="dialer-leads.csv"']);
    }

    public function store()
    {
        $this->permit();
        $data = request()->validate(['lead_ids' => 'required|array|min:1|max:10', 'lead_ids.*' => 'required|integer|distinct', 'request_key' => 'required|uuid', 'destinations' => 'nullable|array', 'destinations.*' => ['string', 'regex:/^\+[1-9][0-9]{7,14}$/']]);
        $batch = $this->dialer->create(array_map('intval', $data['lead_ids']), $this->currentUser(), $data['request_key'], array_intersect_key($data['destinations'] ?? [], array_flip($data['lead_ids'])));
        if ($batch->data['mode'] === 'bridge') {
            $this->dialer->submitBridge($batch);
        }

        return response()->json($this->payload($batch->fresh()));
    }

    private function batch(int $id)
    {
        $this->permit();

        return $this->records->getModel()->where('kind', 'parallel_call')->where('user_id', $this->currentUser()->id)->findOrFail($id);
    }

    private function payload($batch): array
    {
        $winner = $batch->data['winner'] ?? null;

        return ['id' => $batch->id, 'status' => $batch->status, 'mode' => $batch->data['mode'], 'targets' => $batch->data['targets'], 'winner' => $winner, 'winner_url' => $winner ? route('admin.workspace.leads.view', $winner['organization_id']) : null];
    }

    public function show(int $id)
    {
        return response()->json($this->payload($this->batch($id)));
    }

    public function stop(int $id)
    {
        $this->dialer->stop($this->batch($id));

        return response()->json(['status' => 'canceled']);
    }

    public function callback(int $id, string $event)
    {
        abort_unless(in_array($event, ['answer', 'ring', 'dial', 'end', 'recording', 'transcript']), 404);
        if ($event === 'answer') {
            $body = $this->dialer->answer($id);
        } else {
            $this->dialer->event($id, $event);
            $body = '';
        }

        return response('<?xml version="1.0" encoding="UTF-8"?><Response>'.$body.'</Response>')->header('Content-Type', 'application/xml');
    }
}
