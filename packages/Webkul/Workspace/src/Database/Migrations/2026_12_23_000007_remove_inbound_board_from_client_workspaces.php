<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * The Inbound board is BlackSync's own. An earlier migration also added an empty one to client workspaces; take it out
 * there, only when it is exactly that board and holds no deal. BlackSync's own board is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! app(Tenancy::class)->current()) {
            return;
        }
        $board = DB::table('lead_pipelines')->where('name', 'Inbound')->first();
        if (! $board || DB::table('leads')->where('lead_pipeline_id', $board->id)->exists()) {
            return;
        }
        $codes = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $board->id)->orderBy('sort_order')->pluck('code')->all();
        if ($codes !== ['new-inbound-lead', 'contact-attempted', 'contacted', 'discovery-call-booked', 'won', 'lost']) {
            return;
        }
        DB::transaction(function () use ($board) {
            DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $board->id)->delete();
            DB::table('lead_pipelines')->where('id', $board->id)->delete();
        });
    }

    public function down(): void {}
};
