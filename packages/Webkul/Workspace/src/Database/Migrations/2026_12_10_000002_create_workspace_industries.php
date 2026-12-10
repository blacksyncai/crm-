<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Webkul\Workspace\Services\IndustryClassifier;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_industries', function (Blueprint $table) {
            $table->increments('id');
            $table->string('classification_key', 150)->nullable()->unique();
            $table->string('name', 120);
            $table->string('normalized_name', 120)->unique();
            $table->timestamps();
        });
        Schema::create('workspace_industry_assignments', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 20);
            $table->unsignedInteger('entity_id');
            $table->unsignedInteger('industry_id')->nullable();
            $table->foreign('industry_id')->references('id')->on('workspace_industries')->nullOnDelete();
            $table->string('method', 20);
            $table->json('evidence');
            $table->unsignedInteger('assigned_by')->nullable();
            $table->foreign('assigned_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['entity_type', 'entity_id']);
            $table->index(['industry_id', 'entity_type']);
        });
        app(IndustryClassifier::class)->seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_industry_assignments');
        Schema::dropIfExists('workspace_industries');
    }
};
