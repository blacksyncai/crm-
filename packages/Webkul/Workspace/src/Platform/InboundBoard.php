<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Lead\Repositories\LeadRepository;

/**
 * The Inbound board: website form leads only. Every submission lands in "New inbound lead"; from "Discovery call booked"
 * (or any stage) a deal moves into the main pipeline, or is closed. Outbound work never lands here.
 */
class InboundBoard
{
    public const NAME = 'Inbound';

    public const STAGES = ['new-inbound-lead' => 'New inbound lead', 'contact-attempted' => 'Contact attempted', 'contacted' => 'Contacted', 'discovery-call-booked' => 'Discovery call booked'];

    public static function pipeline(): ?object
    {
        return DB::table('lead_pipelines')->whereRaw('LOWER(name) = ?', [mb_strtolower(self::NAME)])->orderBy('id')->first();
    }

    public static function install(): object
    {
        return DB::transaction(function () {
            if ($existing = self::pipeline()) {
                return $existing;
            }
            $id = DB::table('lead_pipelines')->insertGetId(['name' => self::NAME, 'is_default' => 0, 'rotten_days' => 7, 'created_at' => now(), 'updated_at' => now()]);
            $order = 1;
            foreach (self::STAGES as $code => $name) {
                DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => $name, 'code' => $code, 'sort_order' => $order, 'probability' => [5, 10, 20, 35][$order - 1]]);
                $order++;
            }
            DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => 'Won', 'code' => 'won', 'sort_order' => $order++, 'probability' => 100]);
            DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => 'Closed', 'code' => 'lost', 'sort_order' => $order, 'probability' => 0]);

            return DB::table('lead_pipelines')->find($id);
        });
    }

    public static function firstStage(int $pipelineId): ?object
    {
        return DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipelineId)->whereNotIn('code', ['won', 'lost'])->orderBy('sort_order')->first();
    }

    /** The main sales pipeline deals graduate into: the default one, never the Inbound board itself. */
    public static function main(): ?object
    {
        $inbound = self::pipeline()?->id;

        return DB::table('lead_pipelines')->when($inbound, fn ($q) => $q->where('id', '!=', $inbound))->orderByDesc('is_default')->orderBy('id')->first();
    }

    /** Point every website form connection at the board's first stage. */
    public static function route(): int
    {
        $pipeline = self::pipeline() ?? self::install();
        $stage = self::firstStage($pipeline->id);
        $changed = 0;
        foreach (DB::table('workspace_connections')->where('kind', 'ingestion')->where('provider', 'website')->get(['id', 'data']) as $connection) {
            $data = json_decode((string) $connection->data, true) ?: [];
            if ((int) ($data['pipeline_id'] ?? 0) === (int) $pipeline->id && (int) ($data['stage_id'] ?? 0) === (int) $stage->id) {
                continue;
            }
            $data['previous_pipeline'] = ['pipeline_id' => $data['pipeline_id'] ?? null, 'stage_id' => $data['stage_id'] ?? null];
            $data['pipeline_id'] = $pipeline->id;
            $data['stage_id'] = $stage->id;
            DB::table('workspace_connections')->where('id', $connection->id)->update(['data' => json_encode($data), 'updated_at' => now()]);
            $changed++;
        }

        return $changed;
    }

    /** Move a deal from the board into the main pipeline's first stage, or close it. Returns the stage it landed in. */
    public static function graduate(int $dealId, string $to): object
    {
        $repository = app(LeadRepository::class);
        $deal = $repository->findOrFail($dealId);
        $inbound = self::pipeline();
        abort_unless($inbound && (int) $deal->lead_pipeline_id === (int) $inbound->id, 422, 'This deal is not on the Inbound board.');
        if ($to === 'close') {
            $stage = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $inbound->id)->where('code', 'lost')->first();
            $values = ['lead_pipeline_stage_id' => $stage->id];
        } else {
            $main = self::main() ?? abort(422, 'There is no main pipeline to move into.');
            $stage = self::firstStage($main->id) ?? abort(422, 'The main pipeline has no open stage.');
            $values = ['lead_pipeline_id' => $main->id, 'lead_pipeline_stage_id' => $stage->id];
        }
        Event::dispatch('lead.update.before', $dealId);
        $deal = $repository->update(['entity_type' => 'leads'] + $values, $dealId, array_keys($values));
        Event::dispatch('lead.update.after', $deal);

        return $stage;
    }

    /**
     * Website deals still untouched in the main pipeline: in its first stage, or in the stage website forms landed in
     * before the board existed. What "Bring in" would move.
     */
    public static function strays()
    {
        $main = self::main();
        $first = $main ? self::firstStage($main->id) : null;
        if (! $first) {
            return collect();
        }
        $stages = DB::table('workspace_connections')->where('kind', 'ingestion')->where('provider', 'website')->pluck('data')
            ->map(fn ($d) => (json_decode((string) $d, true) ?: [])['previous_pipeline']['stage_id'] ?? null)->filter()->push($first->id)->unique()->all();
        $stages = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $main->id)->whereIn('id', $stages)->whereNotIn('code', ['won', 'lost'])->pluck('id');

        return DB::table('leads')->where('lead_pipeline_id', $main->id)->whereIn('lead_pipeline_stage_id', $stages)->where('title', 'like', '%Website inquiry')->pluck('id');
    }
}
