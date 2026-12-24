<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\Workspace\Repositories\TaskPipelineRepository;

return new class extends Migration
{
    /**
     * The third default board is now "Admin work". Renames the earlier default where it was created,
     * and gives it the Admin work columns only while it still has its original columns and no tasks.
     */
    public function up(): void
    {
        if (! Schema::hasTable('workspace_task_pipelines')) {
            return;
        }
        $old = ['Backlog', 'In progress', 'In review', 'Shipped'];
        foreach (DB::table('workspace_task_pipelines')->where('name', 'Backend, production and engineering')->get() as $board) {
            $values = ['name' => 'Admin work', 'updated_at' => now()];
            $untouched = array_column(json_decode($board->stages, true) ?: [], 'name') === $old;
            $empty = ! DB::table('workspace_task_states')->where('pipeline_id', $board->id)->exists();
            if ($untouched && $empty) {
                $values['stages'] = json_encode(TaskPipelineRepository::stages(TaskPipelineRepository::DEFAULTS['Admin work']));
            }
            DB::table('workspace_task_pipelines')->where('id', $board->id)->update($values);
        }
    }

    public function down(): void {}
};
