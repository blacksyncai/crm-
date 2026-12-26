<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Lead\Models\LeadProxy;
use Webkul\Workspace\Repositories\CustomerRepository;

class RecordObserver
{
    public function register(): void
    {
        LeadProxy::modelClass()::updated(function ($lead) {
            if (! $lead->wasChanged('lead_pipeline_stage_id')) {
                return;
            }
            if ($lead->stage?->code === 'won' && $lead->person?->organization_id) {
                app(CustomerRepository::class)->getModel()->newQuery()->firstOrCreate(['organization_id' => $lead->person->organization_id], ['customer_type' => 'custom', 'lifecycle' => 'onboarding', 'started_at' => now(), 'data' => ['origin' => 'won_opportunity', 'billing_verified' => false]]);
            }
            $last = DB::table('workspace_stage_history')->where('lead_id', $lead->id)->latest('id')->first();
            DB::table('workspace_stage_history')->insert(['lead_id' => $lead->id, 'previous_stage_id' => $lead->getRawOriginal('lead_pipeline_stage_id'), 'new_stage_id' => $lead->lead_pipeline_stage_id, 'user_id' => auth()->guard('user')->id(), 'actor' => auth()->guard('user')->check() ? 'human' : 'integration', 'entered_at' => now(), 'seconds_in_previous_stage' => $last ? max(0, now()->timestamp - Carbon::parse($last->entered_at)->timestamp) : null]);
            AttributionService::audit('opportunity.stage_changed', 'lead', $lead->id, ['from' => $lead->getRawOriginal('lead_pipeline_stage_id'), 'to' => $lead->lead_pipeline_stage_id]);
            rescue(fn () => app(PipelineRules::class)->apply($lead), report: true);
            rescue(fn () => app(Sequences::class)->onStage($lead->fresh()), report: true);
        });
        // A deal created straight into a stage (a booking, an import, an AI call) follows that stage's move rule too.
        LeadProxy::modelClass()::created(function ($lead) {
            rescue(fn () => app(PipelineRules::class)->apply($lead), report: true);
            rescue(fn () => app(Sequences::class)->onStage($lead->fresh()), report: true);
        });
        ActivityProxy::modelClass()::saved(function ($activity) {
            if (! $activity->is_done || ! in_array($activity->type, ['call', 'meeting'])) {
                return;
            }
            $ids = DB::table('workspace_organization_activities')->where('activity_id', $activity->id)->pluck('organization_id')->all();
            $personIds = DB::table('person_activities')->where('activity_id', $activity->id)->pluck('person_id');
            $ids = array_unique(array_merge($ids, DB::table('persons')->whereIn('id', $personIds)->whereNotNull('organization_id')->pluck('organization_id')->all()));
            DB::table('workspace_lead_profiles')->whereIn('organization_id', $ids)->update(['last_contact_at' => $activity->schedule_from ?? $activity->updated_at ?? now()]);
        });
    }
}
