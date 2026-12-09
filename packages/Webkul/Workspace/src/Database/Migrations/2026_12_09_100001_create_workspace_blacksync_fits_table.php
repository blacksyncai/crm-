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
        /*
         * How well a company fits BlackSync (AI phone agents), where BlackSync would plug
         * into their stack, and the angle to pitch. One row per company.
         */
        Schema::create('workspace_blacksync_fits', function (Blueprint $table) {
            $table->integer('organization_id')->unsigned()->primary();
            $table->foreign('organization_id')->references('id')->on('organizations')->onDelete('cascade');

            $table->string('website', 255)->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('fit', 20)->nullable()->index();
            $table->json('analysis')->nullable();
            $table->json('signals')->nullable();
            $table->string('source', 20)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('analyzed_at')->nullable()->index();

            $table->integer('analyzed_by')->unsigned()->nullable();
            $table->foreign('analyzed_by')->references('id')->on('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_blacksync_fits');
    }
};
