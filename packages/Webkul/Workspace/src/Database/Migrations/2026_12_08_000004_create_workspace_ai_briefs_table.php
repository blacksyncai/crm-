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
        Schema::create('workspace_ai_briefs', function (Blueprint $table) {
            $table->integer('organization_id')->unsigned()->primary();
            $table->foreign('organization_id')->references('id')->on('organizations')->onDelete('cascade');

            $table->json('content');

            $table->integer('generated_by')->unsigned()->nullable();
            $table->foreign('generated_by')->references('id')->on('users')->onDelete('set null');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_ai_briefs');
    }
};
