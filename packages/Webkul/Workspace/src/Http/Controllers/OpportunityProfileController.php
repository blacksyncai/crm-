<?php

namespace Webkul\Workspace\Http\Controllers;

use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Repositories\OpportunityProfileRepository;

class OpportunityProfileController extends Controller
{
    public function save(int $id, LeadRepository $leads, OpportunityProfileRepository $profiles)
    {
        $lead = $leads->findOrFail($id);
        $this->ensureOwnerVisible($lead->user_id);
        $rules = ['currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'contract_months' => 'nullable|integer|min:1|max:240', 'probability' => 'nullable|integer|min:0|max:100', 'recurring_start_at' => 'nullable|date', 'next_action' => 'nullable|string|max:255'];
        foreach (['mrr', 'implementation_fee', 'pilot_fee', 'annual_contract_value', 'total_contract_value', 'usage_estimate'] as $field) {
            $rules[$field] = 'nullable|numeric|min:0|max:9999999999';
        }
        $data = request()->validate($rules);
        $profile = $profiles->getModel()->newQuery()->firstOrNew(['lead_id' => $lead->id]);
        $profile->fill(collect($data)->except('next_action')->all());
        $profile->data = array_merge($profile->data ?? [], ['next_action' => $data['next_action'] ?? null]);
        $profile->save();
        AttributionService::audit('opportunity.estimates_updated', 'lead', $id, ['fields' => array_keys($data)]);

        return back()->with('success', 'Opportunity estimates saved. These values are forecasts, not actual subscription revenue.');
    }
}
