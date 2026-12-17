<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every tool call an AI connector makes: the audit trail, the idempotency store
 * and the undo snapshots behind AI Integrations. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('workspace_mcp_calls')) {
            return;
        }

        Schema::create('workspace_mcp_calls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('connection_id')->nullable()->index();
            $table->unsignedInteger('user_id')->index();
            $table->string('client_name', 100)->nullable();
            $table->string('tool', 80)->index();
            $table->string('access', 10);
            $table->string('status', 30)->index();
            $table->json('arguments')->nullable();
            $table->longText('result')->nullable();
            $table->text('error')->nullable();
            $table->string('idempotency_key', 120)->nullable();
            $table->char('request_hash', 64)->nullable();
            $table->longText('undo')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_mcp_calls');
    }
};
