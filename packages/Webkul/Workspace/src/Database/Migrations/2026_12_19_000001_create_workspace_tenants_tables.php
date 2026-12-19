<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Self-serve workspaces. Each business that signs up gets its own database; these
 * tables live in the main database and say which database an email belongs to.
 * (They also exist, empty and unused, in every workspace database.)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workspace_tenants')) {
            Schema::create('workspace_tenants', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 40)->unique();
                $table->string('name', 150);
                $table->string('database', 64)->unique();
                $table->string('owner_email', 191);
                $table->string('owner_name', 150)->nullable();
                $table->string('status', 20)->default('provisioning')->index();
                $table->timestamp('trial_ends_at')->nullable();
                $table->string('stripe_customer_id', 64)->nullable();
                $table->string('stripe_subscription_id', 64)->nullable();
                $table->string('subscription_status', 30)->nullable();
                $table->timestamp('current_period_end')->nullable();
                $table->unsignedInteger('seats')->default(1);
                $table->json('data')->nullable();
                $table->text('error')->nullable();
                $table->timestamp('ready_at')->nullable();
                $table->timestamp('billing_synced_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('workspace_tenant_members')) {
            Schema::create('workspace_tenant_members', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->string('email', 191)->unique();
                $table->string('role', 20)->default('member');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_tenant_members');
        Schema::dropIfExists('workspace_tenants');
    }
};
