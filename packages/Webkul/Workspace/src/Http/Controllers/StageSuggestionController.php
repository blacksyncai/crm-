<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Contact\Models\Organization;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Services\LeadInsights;

/** Stage moves Jarvis suggests from each lead's emails and meetings. Nothing moves until someone approves. */
class StageSuggestionController extends Controller
{
    public function __construct(protected LeadRepository $leadRepository) {}

    /** Open suggestions the viewer may act on, each still matching where its deal sits now. */
    protected function suggestions(): array
    {
        $ids = $this->authorizedUserIds();
        $rows = DB::table('workspace_records as r')->join('organizations as o', 'o.id', '=', 'r.organization_id')
            ->where('r.kind', 'email_memory')->where('r.status', 'suggested')
            // Evidence comes from a mailbox, so only its owner sees it.
            ->where('r.user_id', $this->currentUser()->id)
            ->when($ids !== null, fn ($q) => $q->whereIn('o.user_id', $ids))
            ->orderByDesc('r.updated_at')->limit(500)->get(['r.organization_id', 'r.data', 'o.name as company']);
        $out = [];
        foreach ($rows as $row) {
            $memory = json_decode($row->data, true) ?: [];
            foreach ($memory['suggestions'] ?? [] as $s) {
                $out[$s['deal_id']] = $s + ['organization_id' => $row->organization_id, 'company' => $row->company, 'summary' => $memory['summary'] ?? ''];
            }
        }
        if (! $out) {
            return [];
        }
        $deals = DB::table('leads')->leftJoin('persons as p', 'p.id', '=', 'leads.person_id')->leftJoin('lead_pipelines as pl', 'pl.id', '=', 'leads.lead_pipeline_id')
            ->whereIn('leads.id', array_keys($out))->when($ids !== null, fn ($q) => $q->whereIn('leads.user_id', $ids))
            ->get(['leads.id', 'leads.title', 'leads.lead_value', 'leads.lead_pipeline_stage_id', 'p.name as contact', 'pl.name as pipeline'])->keyBy('id');

        return collect($out)->filter(fn ($s, $id) => ($deal = $deals->get($id)) && (int) $deal->lead_pipeline_stage_id === (int) $s['from_stage_id'])
            ->map(fn ($s, $id) => $s + ['title' => $deals[$id]->title, 'contact' => $deals[$id]->contact, 'pipeline' => $deals[$id]->pipeline, 'value' => (float) $deals[$id]->lead_value])
            ->sortByDesc(fn ($s) => collect($s['evidence'])->max('at'))->values()->all();
    }

    public function index(): View
    {
        $ids = $this->authorizedUserIds();
        $total = Organization::query()->when($ids !== null, fn ($q) => $q->whereIn('user_id', $ids))->count();
        $checked = DB::table('workspace_lead_profiles as p')->join('organizations as o', 'o.id', '=', 'p.organization_id')->whereNotNull('p.insights_at')
            ->when($ids !== null, fn ($q) => $q->whereIn('o.user_id', $ids))->count();

        return view('workspace::opportunities.suggestions', ['suggestions' => $this->suggestions(), 'checked' => $checked, 'total' => $total]);
    }

    /** Move the deals the person ticked, each only if it still sits where the suggestion started. */
    public function apply()
    {
        $data = request()->validate(['deal_ids' => 'required|array|min:1|max:200', 'deal_ids.*' => 'integer', 'confirmed' => 'accepted']);
        $open = collect($this->suggestions())->keyBy('deal_id');
        $moved = 0;
        $touched = [];
        foreach ($data['deal_ids'] as $id) {
            $s = $open->get((int) $id);
            if (! $s) {
                continue;
            }
            $lead = $this->leadRepository->findOrFail($s['deal_id']);
            $this->ensureOwnerVisible($lead->user_id);
            $stage = $lead->pipeline->stages()->where('id', $s['to_stage_id'])->firstOrFail();
            Event::dispatch('lead.update.before', $lead->id);
            $lead = $this->leadRepository->update(['entity_type' => 'leads', 'lead_pipeline_stage_id' => $stage->id], $lead->id, ['lead_pipeline_stage_id']);
            Event::dispatch('lead.update.after', $lead);
            AttributionService::audit('deal.stage_suggestion_approved', 'lead', $lead->id, ['from' => $s['from_stage'], 'to' => $s['to_stage'], 'reason' => $s['reason']]);
            $moved++;
            $touched[$s['organization_id']] = true;
        }
        foreach (array_keys($touched) as $orgId) {
            ($org = Organization::query()->with('persons')->find($orgId)) && app(LeadInsights::class)->refresh($org);
        }
        $message = $moved ? 'Moved '.$moved.' deal'.($moved > 1 ? 's' : '').'.' : 'Nothing moved: those deals changed since the suggestion.';

        return request()->wantsJson() ? response()->json(['moved' => $moved, 'message' => $message]) : back()->with('success', $message);
    }

    /** Dismiss one suggestion: it stays dismissed until new email evidence arrives. */
    public function dismiss(int $id)
    {
        $lead = $this->leadRepository->findOrFail($id);
        $this->ensureOwnerVisible($lead->user_id);
        $orgId = DB::table('persons')->where('id', $lead->person_id)->value('organization_id');
        foreach (DB::table('workspace_records')->where('kind', 'email_memory')->where('organization_id', $orgId)->get() as $row) {
            $data = json_decode($row->data, true) ?: [];
            $data['dismissed'][$id] = $data['signature'] ?? '';
            $data['suggestions'] = array_values(array_filter($data['suggestions'] ?? [], fn ($s) => (int) $s['deal_id'] !== $id));
            DB::table('workspace_records')->where('id', $row->id)->update(['data' => json_encode($data), 'status' => $data['suggestions'] ? 'suggested' : 'ready']);
        }

        return request()->wantsJson() ? response()->json(['message' => 'Suggestion dismissed.']) : back()->with('success', 'Suggestion dismissed.');
    }
}
