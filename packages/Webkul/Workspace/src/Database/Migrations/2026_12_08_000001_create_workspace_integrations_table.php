<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('workspace_integrations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('provider', 32);
            $table->string('name');
            $table->text('credentials');
            $table->boolean('auto_sync')->default(true);
            $table->string('status', 16)->default('idle');
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();

            $table->integer('user_id')->unsigned()->nullable();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');

            $table->integer('created_by')->unsigned()->nullable();
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');

            $table->timestamps();
        });

        Schema::create('workspace_sync_runs', function (Blueprint $table) {
            $table->increments('id');

            $table->integer('integration_id')->unsigned();
            $table->foreign('integration_id')->references('id')->on('workspace_integrations')->onDelete('cascade');

            $table->string('status', 16)->default('queued');
            $table->boolean('is_incremental')->default(false);
            $table->json('stats')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();

            $table->integer('triggered_by')->unsigned()->nullable();
            $table->foreign('triggered_by')->references('id')->on('users')->onDelete('set null');

            $table->timestamps();
        });

        Schema::create('workspace_sync_links', function (Blueprint $table) {
            $table->increments('id');

            $table->integer('integration_id')->unsigned();
            $table->foreign('integration_id')->references('id')->on('workspace_integrations')->onDelete('cascade');

            $table->string('external_type', 32);
            $table->string('external_id', 191);
            $table->string('entity_type', 32);
            $table->unsignedInteger('entity_id');
            $table->timestamps();

            $table->unique(['integration_id', 'external_type', 'external_id'], 'workspace_sync_links_external_unique');
            $table->index(['entity_type', 'entity_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_sync_links');

        Schema::dropIfExists('workspace_sync_runs');

        Schema::dropIfExists('workspace_integrations');
    }
};
