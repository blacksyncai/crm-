<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Board state for tasks (activities of type "lunch"): column, order, priority and points.
     */
    public function up(): void
    {
        Schema::create('workspace_task_states', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('activity_id')->unique();
            $table->foreign('activity_id')->references('id')->on('activities')->onDelete('cascade');
            $table->string('status', 20)->default('todo')->index();
            $table->string('priority', 10)->default('normal');
            $table->unsignedSmallInteger('points')->default(10);
            $table->integer('position')->default(0);
            $table->unsignedSmallInteger('points_awarded')->nullable();
            $table->unsignedInteger('awarded_to')->nullable();
            $table->foreign('awarded_to')->references('id')->on('users')->onDelete('set null');
            $table->index(['awarded_to', 'completed_at']);
            $table->unsignedInteger('completed_by')->nullable();
            $table->foreign('completed_by')->references('id')->on('users')->onDelete('set null');
            $table->timestamp('completed_at')->nullable()->index();
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_task_states');
    }
};
