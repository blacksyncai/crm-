<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Optional pipeline presets, installed into the CRM's own pipelines. Follow-ups stay as tasks, not extra stages. */
class Pipelines
{
    public const PRESETS = [
        'acquisitions' => ['name' => 'Acquisitions', 'stages' => ['New', 'Contacted', 'Qualified', 'Offer', 'Under Contract']],
        'listings' => ['name' => 'Listings', 'stages' => ['New', 'Contacted', 'Appointment', 'Listing Signed']],
        // Wholesaling workspaces only (see Wholesaling::enabled); "Closed" and "Lost" are added below.
        'wholesaling' => ['name' => 'Wholesaling', 'stages' => ['New seller lead', 'Contacted', 'Appointment', 'Offer made', 'Under contract', 'Dispositions', 'Assigned'], 'wholesale' => true],
    ];

    public function install(string $preset): object
    {
        $definition = self::PRESETS[$preset] ?? abort(422, 'Unknown pipeline preset.');

        return DB::transaction(function () use ($definition) {
            $existing = DB::table('lead_pipelines')->whereRaw('LOWER(name) = ?', [mb_strtolower($definition['name'])])->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            $id = DB::table('lead_pipelines')->insertGetId(['name' => $definition['name'], 'is_default' => 0, 'rotten_days' => 30, 'created_at' => now(), 'updated_at' => now()]);
            $order = 1;
            foreach ($definition['stages'] as $stage) {
                DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => $stage, 'code' => Str::slug($stage), 'sort_order' => $order++, 'probability' => min(90, ($order - 1) * 15)]);
            }
            DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => 'Closed', 'code' => 'won', 'sort_order' => $order++, 'probability' => 100]);
            DB::table('lead_pipeline_stages')->insert(['lead_pipeline_id' => $id, 'name' => 'Lost', 'code' => 'lost', 'sort_order' => $order, 'probability' => 0]);

            return DB::table('lead_pipelines')->find($id);
        });
    }
}
