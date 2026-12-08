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
        Schema::create('workspace_notification_settings', function (Blueprint $table) {
            $table->integer('user_id')->unsigned()->primary();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->boolean('email_enabled')->default(true);
            $table->json('muted_types')->nullable();
            $table->timestamps();
        });

        Schema::create('workspace_reminders', function (Blueprint $table) {
            $table->integer('activity_id')->unsigned()->primary();
            $table->foreign('activity_id')->references('id')->on('activities')->onDelete('cascade');

            $table->timestamp('reminded_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_reminders');

        Schema::dropIfExists('workspace_notification_settings');
    }
};
