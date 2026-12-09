<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_organization_activities', function (Blueprint $table) {
            $table->unsignedInteger('organization_id');
            $table->unsignedInteger('activity_id');
            $table->foreign('organization_id')->references('id')->on('organizations')->cascadeOnDelete();
            $table->foreign('activity_id')->references('id')->on('activities')->cascadeOnDelete();
            $table->unique(['organization_id', 'activity_id'], 'workspace_company_activity_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_organization_activities');
    }
};
