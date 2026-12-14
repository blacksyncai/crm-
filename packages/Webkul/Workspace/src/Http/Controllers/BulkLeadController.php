<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Platform\AttributionService;

class BulkLeadController extends Controller
{
    public function __invoke(OrganizationRepository $organizations, LeadRepository $leads)
    {
        $data = request()->validate(['ids' => 'required|array|min:1|max:300', 'ids.*' => 'required|integer|distinct', 'owner_id' => 'nullable|integer|exists:users,id', 'pipeline_id' => 'nullable|integer|exists:lead_pipelines,id', 'tags' => 'nullable|string|max:1500']);
        $visible = $this->scopeOwned($organizations->getModel()->newQuery())->whereIn('id', $data['ids'])->pluck('id')->all();
        abort_unless(count($visible) === count($data['ids']), 403, 'Selection contains records outside your access.');
        if (! empty($data['owner_id'])) {
            abort_unless(DB::table('users')->where('id', $data['owner_id'])->where('status', 1)->exists(), 422);
            $this->ensureOwnerVisible((int) $data['owner_id']);
        }
        $tags = collect(explode(',', $data['tags'] ?? ''))->map(fn ($t) => trim($t))->filter()->unique();
        abort_if($tags->contains(fn ($t) => mb_strlen($t) > 80), 422, 'Tags must be at most 80 characters.');
        DB::transaction(function () use ($data, $visible, $tags, $leads) {
            foreach ($visible as $id) {
                $org = DB::table('organizations')->where('id', $id)->lockForUpdate()->firstOrFail();
                $this->ensureOwnerVisible($org->user_id);
                if (! empty($data['owner_id'])) {
                    DB::table('organizations')->where('id', $id)->update(['user_id' => $data['owner_id'], 'updated_at' => now()]);
                }
                foreach ($tags as $tag) {
                    DB::table('workspace_lead_labels')->insertOrIgnore(['organization_id' => $id, 'label' => $tag]);
                }
                if (! empty($data['pipeline_id'])) {
                    $stage = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $data['pipeline_id'])->orderBy('sort_order')->first();
                    abort_unless($stage, 422, 'Selected pipeline has no stages.');
                    $deals = $this->scopeOwned($leads->getModel()->newQuery())->whereIn('person_id', DB::table('persons')->where('organization_id', $id)->select('id'))->whereHas('stage', fn ($q) => $q->whereNotIn('code', ['won', 'lost']))->get();
                    foreach ($deals as $deal) {
                        $deal->lead_pipeline_id = $data['pipeline_id'];
                        $deal->lead_pipeline_stage_id = $stage->id;
                        $deal->save();
                    }
                }
                AttributionService::audit('lead.bulk_updated', 'organization', $id, ['owner_changed' => ! empty($data['owner_id']), 'pipeline' => $data['pipeline_id'] ?? null, 'tags' => $tags->all()]);
            }
        });

        return back()->with('success', count($visible).' leads updated.');
    }
}
