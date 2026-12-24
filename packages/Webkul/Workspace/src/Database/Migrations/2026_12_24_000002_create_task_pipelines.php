<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Task pipelines: named boards with their own columns (Client work, Sales and follow-up, Engineering…).
     * Tasks without a pipeline stay on the General board with its To do / In progress / In review / Done columns.
     * Only adds a table and two empty columns: no existing row changes.
     */
    public function up(): void
    {
        Schema::create('workspace_task_pipelines', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 100);
            $table->json('stages');
            $table->integer('position')->default(0);
            $table->unsignedInteger('created_by')->nullable();
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
            $table->timestamps();
        });

        Schema::table('workspace_task_states', function (Blueprint $table) {
            $table->unsignedInteger('pipeline_id')->nullable()->after('status');
            $table->foreign('pipeline_id')->references('id')->on('workspace_task_pipelines')->onDelete('set null');
            $table->string('stage', 40)->nullable()->after('pipeline_id');
        });
    }

    public function down(): void
    {
        Schema::table('workspace_task_states', function (Blueprint $table) {
            $table->dropForeign(['pipeline_id']);
            $table->dropColumn(['pipeline_id', 'stage']);
        });
        Schema::dropIfExists('workspace_task_pipelines');
    }
};
