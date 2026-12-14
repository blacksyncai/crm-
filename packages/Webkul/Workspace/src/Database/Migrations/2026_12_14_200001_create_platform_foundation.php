<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\Workspace\Platform\AttributionService;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_acquisition_sources', function (Blueprint $t) {
            $t->increments('id');
            $t->string('code', 80)->unique();
            $t->string('label', 120);
            $t->string('icon', 40)->default('inbox');
            $t->string('color', 7)->nullable();
            $t->text('description')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('workspace_lead_profiles', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('organization_id')->unique();
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $t->unsignedInteger('original_source_id')->nullable();
            $t->foreign('original_source_id')->references('id')->on('workspace_acquisition_sources')->nullOnDelete();
            $t->unsignedInteger('latest_source_id')->nullable();
            $t->foreign('latest_source_id')->references('id')->on('workspace_acquisition_sources')->nullOnDelete();
            $t->timestamp('acquired_at')->nullable()->index();
            $t->timestamp('last_contact_at')->nullable()->index();
            $t->timestamp('next_follow_up_at')->nullable()->index();
            $t->string('product_interest', 120)->nullable()->index();
            $t->string('lifecycle', 40)->default('prospect')->index();
            $t->unsignedTinyInteger('lead_score')->nullable()->index();
            $t->string('domain', 253)->nullable()->index();
            $t->string('next_action', 255)->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
        });
        Schema::create('workspace_attribution_events', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('organization_id');
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $t->unsignedInteger('source_id');
            $t->foreign('source_id')->references('id')->on('workspace_acquisition_sources');
            $t->string('event_key', 191)->unique();
            $t->string('event_type', 80);
            $t->text('metadata')->nullable();
            $t->timestamp('occurred_at')->nullable()->index();
            $t->timestamps();
            $t->index(['organization_id', 'occurred_at']);
        });
        Schema::create('workspace_external_events', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('connection_id');
            $t->foreign('connection_id')->references('id')->on('workspace_connections')->cascadeOnDelete();
            $t->string('external_id', 191);
            $t->string('event_type', 80);
            $t->longText('payload');
            $t->string('payload_hash', 64);
            $t->string('status', 20)->default('queued')->index();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->text('error')->nullable();
            $t->timestamp('received_at');
            $t->timestamp('available_at')->nullable()->index();
            $t->timestamp('processed_at')->nullable();
            $t->unsignedInteger('organization_id')->nullable();
            $t->foreign('organization_id')->references('id')->on('organizations')->nullOnDelete();
            $t->timestamps();
            $t->unique(['connection_id', 'external_id'], 'workspace_event_external_unique');
        });
        Schema::create('workspace_opportunity_profiles', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('lead_id')->unique();
            $t->foreign('lead_id')->references('id')->on('leads')->cascadeOnDelete();
            foreach (['mrr', 'implementation_fee', 'pilot_fee', 'annual_contract_value', 'total_contract_value', 'usage_estimate'] as $col) {
                $t->decimal($col, 14, 4)->nullable();
            }$t->string('currency', 3);
            $t->unsignedSmallInteger('contract_months')->nullable();
            $t->unsignedTinyInteger('probability')->nullable();
            $t->date('recurring_start_at')->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
        });
        Schema::create('workspace_stage_history', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('lead_id');
            $t->foreign('lead_id')->references('id')->on('leads')->cascadeOnDelete();
            $t->unsignedInteger('previous_stage_id')->nullable();
            $t->unsignedInteger('new_stage_id')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $t->string('actor', 80);
            $t->string('reason', 255)->nullable();
            $t->timestamp('entered_at');
            $t->unsignedInteger('seconds_in_previous_stage')->nullable();
            $t->index(['lead_id', 'entered_at']);
        });
        Schema::create('workspace_audit_log', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('user_id')->nullable();
            $t->string('actor', 120);
            $t->string('action', 120)->index();
            $t->string('entity_type', 40);
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->json('changes')->nullable();
            $t->timestamp('created_at');
            $t->index(['entity_type', 'entity_id']);
        });
        Schema::create('workspace_task_triggers', function (Blueprint $t) {
            $t->id();
            $t->string('trigger_key', 191)->unique();
            $t->unsignedInteger('activity_id');
            $t->foreign('activity_id')->references('id')->on('activities')->cascadeOnDelete();
            $t->string('source_type', 40);
            $t->string('source_id', 191);
            $t->timestamp('created_at');
        });
        Schema::create('workspace_suppressions', function (Blueprint $t) {
            $t->id();
            $t->string('account_key', 80)->default('crm');
            $t->string('kind', 20);
            $t->string('value', 255);
            $t->string('reason', 255);
            $t->unsignedInteger('recorded_by')->nullable();
            $t->timestamp('created_at');
            $t->unique(['account_key', 'kind', 'value'], 'workspace_suppression_unique');
        });
        app(AttributionService::class)->seed();
        // Unknown is a truthful backfill; legacy import is used only when an external import link exists.
        $unknown = DB::table('workspace_acquisition_sources')->where('code', 'unknown')->value('id');
        $legacy = DB::table('workspace_acquisition_sources')->where('code', 'legacy_import')->value('id');
        DB::table('organizations')->orderBy('id')->chunkById(200, function ($rows) use ($unknown, $legacy) {
            $imports = DB::table('workspace_sync_links')->where('entity_type', 'organization')->whereIn('entity_id', $rows->pluck('id'))->pluck('entity_id')->all();
            foreach ($rows as $row) {
                DB::table('workspace_lead_profiles')->insertOrIgnore(['organization_id' => $row->id, 'original_source_id' => in_array($row->id, $imports) ? $legacy : $unknown, 'latest_source_id' => in_array($row->id, $imports) ? $legacy : $unknown, 'lifecycle' => 'prospect', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        foreach (['workspace_suppressions', 'workspace_task_triggers', 'workspace_audit_log', 'workspace_stage_history', 'workspace_opportunity_profiles', 'workspace_external_events', 'workspace_attribution_events', 'workspace_lead_profiles', 'workspace_acquisition_sources'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
