<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_customers', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('organization_id')->unique();
            $t->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $t->string('customer_type', 30)->default('custom');
            $t->string('lifecycle', 40)->default('onboarding')->index();
            $t->timestamp('started_at')->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
        });
        Schema::create('workspace_billing_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('connection_id');
            $t->foreign('connection_id')->references('id')->on('workspace_connections')->cascadeOnDelete();
            $t->string('external_customer_id', 100);
            $t->unsignedInteger('customer_id')->nullable();
            $t->foreign('customer_id')->references('id')->on('workspace_customers')->nullOnDelete();
            $t->string('email', 255)->nullable();
            $t->string('name', 255)->nullable();
            $t->string('status', 30)->default('needs_review');
            $t->timestamps();
            $t->unique(['connection_id', 'external_customer_id'], 'workspace_billing_customer_unique');
        });
        Schema::create('workspace_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('connection_id');
            $t->foreign('connection_id')->references('id')->on('workspace_connections')->cascadeOnDelete();
            $t->string('external_id', 100);
            $t->string('external_customer_id', 100)->index();
            $t->unsignedInteger('customer_id')->nullable();
            $t->foreign('customer_id')->references('id')->on('workspace_customers')->nullOnDelete();
            $t->string('status', 40)->index();
            $t->decimal('mrr_minor', 18, 4)->nullable();
            $t->string('currency', 3);
            $t->timestamp('period_end')->nullable()->index();
            $t->boolean('cancel_at_period_end')->default(false);
            $t->timestamp('provider_updated_at')->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
            $t->unique(['connection_id', 'external_id'], 'workspace_subscription_external_unique');
        });
        Schema::create('workspace_receipts', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('connection_id');
            $t->foreign('connection_id')->references('id')->on('workspace_connections')->cascadeOnDelete();
            $t->string('external_id', 100);
            $t->string('external_customer_id', 100)->nullable();
            $t->unsignedInteger('customer_id')->nullable();
            $t->foreign('customer_id')->references('id')->on('workspace_customers')->nullOnDelete();
            $t->bigInteger('amount_minor');
            $t->bigInteger('refunded_minor')->default(0);
            $t->string('currency', 3);
            $t->string('status', 30);
            $t->timestamp('paid_at')->nullable()->index();
            $t->json('data')->nullable();
            $t->timestamps();
            $t->unique(['connection_id', 'external_id'], 'workspace_receipt_external_unique');
        });
        // A historical win creates an onboarding customer record, never fabricated subscription revenue.
        DB::table('organizations')->whereIn('id', DB::table('persons')->join('leads', 'leads.person_id', '=', 'persons.id')->join('lead_pipeline_stages', 'lead_pipeline_stages.id', '=', 'leads.lead_pipeline_stage_id')->where('lead_pipeline_stages.code', 'won')->whereNotNull('persons.organization_id')->select('persons.organization_id'))->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                DB::table('workspace_customers')->insertOrIgnore(['organization_id' => $row->id, 'customer_type' => 'custom', 'lifecycle' => 'onboarding', 'data' => json_encode(['origin' => 'historical_won_opportunity', 'billing_verified' => false]), 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        foreach (['workspace_receipts', 'workspace_subscriptions', 'workspace_billing_links', 'workspace_customers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
