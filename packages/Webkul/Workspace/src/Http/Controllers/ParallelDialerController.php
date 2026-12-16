<?php

namespace Webkul\Workspace\Http\Controllers;

use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Workspace\Repositories\RecordRepository;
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
        request()->validate(['pipeline' => 'nullable|integer|exists:lead_pipelines,id', 'q' => 'nullable|string|max:200']);
        $user = $this->currentUser();
        $owners = $this->dialer->owners($user);
        $pipelines = app(PipelineRepository::class)->all();
        $pipeline = (int) (request('pipeline') ?: $pipelines->first()?->id);
        $leads = app(LeadRepository::class)->getModel()->with(['person.organization', 'stage'])->where('lead_pipeline_id', $pipeline)->whereHas('stage', fn ($q) => $q->whereNotIn('code', ['won', 'lost']))->when($owners !== null, fn ($q) => $q->whereIn('user_id', $owners))->when(request('q'), fn ($q) => $q->where('title', 'like', '%'.addcslashes(request('q'), '%_\\').'%'))->orderBy('id')->limit(200)->get()->filter(fn ($lead) => $lead->person?->organization && $this->dialer->phone($lead->person) && ($owners === null || in_array($lead->person->organization->user_id, $owners)));
        $active = $this->records->getModel()->where('kind', 'parallel_call')->where('user_id', $user->id)->whereIn('status', ['ready', 'submitting', 'unconfirmed', 'ringing', 'connected', 'stopping'])->latest('id')->first();

        return view('workspace::phone.parallel', compact('leads', 'pipelines', 'pipeline', 'active'));
    }

    public function store()
    {
        $this->permit();
        $data = request()->validate(['lead_ids' => 'required|array|min:1|max:10', 'lead_ids.*' => 'required|integer|distinct', 'request_key' => 'required|uuid']);
        $batch = $this->dialer->create(array_map('intval', $data['lead_ids']), $this->currentUser(), $data['request_key']);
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
