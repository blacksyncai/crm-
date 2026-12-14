<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_connection_grants', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('connection_id');
            $t->foreign('connection_id')->references('id')->on('workspace_connections')->cascadeOnDelete();
            $t->unsignedInteger('user_id');
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $t->boolean('can_write')->default(false);
            $t->unique(['connection_id', 'user_id']);
        });
        Schema::create('workspace_native_records', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('connection_id');
            $t->foreign('connection_id')->references('id')->on('workspace_connections')->cascadeOnDelete();
            $t->string('kind', 30);
            $t->string('external_id', 191);
            $t->longText('payload');
            $t->timestamp('fetched_at');
            $t->unique(['connection_id', 'kind', 'external_id'], 'workspace_native_record_unique');
        });
        Schema::create('workspace_campaign_enrollments', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('connection_id');
            $t->foreign('connection_id')->references('id')->on('workspace_connections')->cascadeOnDelete();
            $t->string('campaign_id', 100);
            $t->unsignedInteger('person_id');
            $t->foreign('person_id')->references('id')->on('persons')->cascadeOnDelete();
            $t->string('status', 20)->default('pending');
            $t->string('external_contact_id', 100)->nullable();
            $t->string('error', 255)->nullable();
            $t->unsignedInteger('authorized_by');
            $t->timestamps();
            $t->unique(['connection_id', 'campaign_id', 'person_id'], 'workspace_campaign_membership_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_campaign_enrollments');
        Schema::dropIfExists('workspace_native_records');
        Schema::dropIfExists('workspace_connection_grants');
    }
};
