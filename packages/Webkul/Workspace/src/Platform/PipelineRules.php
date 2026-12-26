<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Lead\Models\LeadProxy;

/**
 * Move rules: "when a deal lands in stage X, move it to pipeline B, stage Y". A rule acts only on
 * deals that land in its stage after it is saved; it never sweeps deals already sitting there.
 */
class PipelineRules
{
    public const KIND = 'pipeline_rule';

    /** Guards against a rule set off by the move another rule just made. */
    protected static bool $running = false;

    /** @return Collection<int, object> */
    public function all()
    {
        return DB::table('workspace_records')->where('kind', self::KIND)->orderBy('id')->get()->map(function ($r) {
            $d = json_decode((string) $r->data, true) ?: [];

            return (object) ['id' => $r->id, 'active' => $r->status === 'active', 'from_stage_id' => (int) ($d['from_stage_id'] ?? 0), 'to_pipeline_id' => (int) ($d['to_pipeline_id'] ?? 0), 'to_stage_id' => (int) ($d['to_stage_id'] ?? 0), 'moved' => (int) ($d['moved'] ?? 0)];
        });
    }

    public function save(int $fromStage, int $toStage, ?int $userId): int
    {
        $from = DB::table('lead_pipeline_stages')->find($fromStage);
        $to = DB::table('lead_pipeline_stages')->find($toStage);
        if (! $from || ! $to) {
            throw ValidationException::withMessages(['from_stage_id' => 'Pick both stages.']);
        }
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_stage_id' => 'Pick a different stage to move deals to.']);
        }
        $rules = $this->all();
        if ($rules->contains(fn ($r) => $r->from_stage_id === (int) $from->id)) {
            throw ValidationException::withMessages(['from_stage_id' => 'That stage already has a rule. Remove it first.']);
        }
        // Follow the chain from the target: if it leads back to the source, deals would bounce forever.
        $next = (int) $to->id;
        for ($i = 0; $i < 50 && ($rule = $rules->firstWhere('from_stage_id', $next)); $i++) {
            if ($rule->to_stage_id === (int) $from->id) {
                throw ValidationException::withMessages(['to_stage_id' => 'Another rule moves deals back from there, so they would bounce between the two. Change that rule first.']);
            }
            $next = $rule->to_stage_id;
        }

        return DB::table('workspace_records')->insertGetId(['kind' => self::KIND, 'title' => 'Move rule', 'status' => 'active', 'user_id' => $userId,
            'data' => json_encode(['from_stage_id' => (int) $from->id, 'to_pipeline_id' => (int) $to->lead_pipeline_id, 'to_stage_id' => (int) $to->id, 'moved' => 0]), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function toggle(int $id): void
    {
        $row = DB::table('workspace_records')->where('kind', self::KIND)->where('id', $id)->first() ?? abort(404);
        DB::table('workspace_records')->where('id', $id)->update(['status' => $row->status === 'active' ? 'paused' : 'active', 'updated_at' => now()]);
    }

    public function delete(int $id): void
    {
        DB::table('workspace_records')->where('kind', self::KIND)->where('id', $id)->delete();
    }

    /** Called when a deal is created in, or moved into, a stage. Follows chained rules, each stage once. */
    public function apply($lead): void
    {
        if (static::$running || ! $lead->lead_pipeline_stage_id) {
            return;
        }
        $rules = $this->all()->where('active', true)->keyBy('from_stage_id');
        if ($rules->isEmpty()) {
            return;
        }
        static::$running = true;
        try {
            $seen = [];
            while (($rule = $rules->get((int) $lead->lead_pipeline_stage_id)) && ! isset($seen[$rule->id])) {
                $seen[$rule->id] = true;
                $stage = DB::table('lead_pipeline_stages')->where('id', $rule->to_stage_id)->first();
                if (! $stage) {
                    break;
                }
                $lead = LeadProxy::modelClass()::find($lead->id);
                // Moves go through the model so stage history, won-customer creation and the audit log still run.
                // The guard stays up, so this loop (not a nested call) follows any chained rule.
                $lead->update(['lead_pipeline_id' => $stage->lead_pipeline_id, 'lead_pipeline_stage_id' => $stage->id]);
                AttributionService::audit('opportunity.moved_by_rule', 'lead', $lead->id, ['rule' => $rule->id, 'to_pipeline' => $stage->lead_pipeline_id, 'to_stage' => $stage->id]);
                $row = DB::table('workspace_records')->find($rule->id);
                $data = json_decode((string) $row->data, true) ?: [];
                $data['moved'] = (int) ($data['moved'] ?? 0) + 1;
                DB::table('workspace_records')->where('id', $rule->id)->update(['data' => json_encode($data), 'updated_at' => now()]);
            }
        } finally {
            static::$running = false;
        }
    }
}
