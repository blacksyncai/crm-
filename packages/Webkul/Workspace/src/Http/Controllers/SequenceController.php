<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Platform\Sequences;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Services\Twilio;

class SequenceController extends Controller
{
    public function __construct(protected Sequences $sequences) {}

    public function index()
    {
        $sequences = $this->sequences->all();
        $editing = request('edit') === 'new' ? 'new' : (request('edit') ? $this->sequences->find((int) request('edit')) : null);
        $runs = is_object($editing) ? DB::table('workspace_records')->where('kind', Sequences::RUN)->where('data->sequence_id', $editing->id)
            ->leftJoin('organizations', 'organizations.id', '=', 'workspace_records.organization_id')->orderByDesc('workspace_records.updated_at')->limit(50)
            ->get(['workspace_records.id', 'workspace_records.status', 'workspace_records.due_at', 'workspace_records.data', 'workspace_records.organization_id', 'organizations.name']) : collect();

        return view('workspace::sequences.index', [
            'sequences' => $sequences, 'editing' => $editing, 'runs' => $runs,
            'pipelines' => DB::table('lead_pipelines')->orderBy('id')->get(['id', 'name']),
            'stages' => DB::table('lead_pipeline_stages')->orderBy('sort_order')->get(['id', 'name', 'lead_pipeline_id']),
            'texting' => app(Twilio::class)->sends(),
            'mailbox' => app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'mailbox')->where('user_id', auth()->guard('user')->id())->exists(),
        ]);
    }

    public function save(?int $id = null)
    {
        $data = request()->validate(['title' => 'required|string|max:120', 'trigger_stage_id' => 'nullable|integer', 'steps' => 'required|array|max:20',
            'steps.*.type' => 'required|in:sms,email,task', 'steps.*.wait_days' => 'nullable|integer|min:0|max:365', 'steps.*.wait_hours' => 'nullable|integer|min:0|max:23',
            'steps.*.subject' => 'nullable|string|max:200', 'steps.*.body' => 'nullable|string|max:4000']);
        $id = $this->sequences->save($id, $data, auth()->guard('user')->id());

        return redirect()->route('admin.workspace.sequences.index', ['edit' => $id])->with('success', 'Follow-up saved.');
    }

    public function status(int $id)
    {
        $status = request()->validate(['status' => 'required|in:active,paused'])['status'];
        if ($status === 'active') {
            // Turning on a follow-up that can't send would quietly stop every lead at its first text or email.
            $types = collect($this->sequences->find($id)->steps)->pluck('type');
            if ($types->contains('sms') && ! app(Twilio::class)->sends()) {
                return back()->withErrors(['status' => 'This follow-up has text steps, but texting isn\'t connected yet. Connect your Twilio number in Settings, Texting (SMS), then turn it on.']);
            }
            $owner = $this->sequences->find($id)->user_id ?? auth()->guard('user')->id();
            if ($types->contains('email') && ! app(ConnectionRepository::class)->getModel()->newQuery()->where('kind', 'mailbox')->where('user_id', $owner)->exists()) {
                return back()->withErrors(['status' => 'This follow-up has email steps, but no mailbox is connected to send them. Connect Gmail or Outlook in Settings, Email & calling, then turn it on.']);
            }
        }
        $this->sequences->setStatus($id, $status);

        return back()->with('success', $status === 'active' ? 'Follow-up is on. Leads you add, or that land in its trigger stage, start getting its steps.' : 'Follow-up paused. Nothing more sends until you turn it back on.');
    }

    public function destroy(int $id)
    {
        $this->sequences->delete($id);

        return redirect()->route('admin.workspace.sequences.index')->with('success', 'Follow-up removed. Leads on it were stopped.');
    }

    public function enroll(int $organizationId)
    {
        abort_unless(DB::table('organizations')->where('id', $organizationId)->exists(), 404);
        $id = (int) request()->validate(['sequence_id' => 'required|integer'])['sequence_id'];
        $added = $this->sequences->enroll($id, $organizationId, auth()->guard('user')->id());

        return back()->with('success', $added ? 'Added to the follow-up. It stops on its own if they reply.' : 'This lead is already on that follow-up.');
    }

    public function stop(int $runId)
    {
        $this->sequences->stop($runId, 'Stopped by '.auth()->guard('user')->user()->name);

        return back()->with('success', 'Follow-up stopped for this lead.');
    }
}
