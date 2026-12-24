<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\TaskPipeline as TaskPipelineContract;

/**
 * A task board with its own columns. Each stage is ['key' => …, 'name' => …, 'done' => bool]; exactly one stage
 * is the finish line, and moving a task there finishes it and awards its points.
 */
class TaskPipeline extends Model implements TaskPipelineContract
{
    protected $table = 'workspace_task_pipelines';

    protected $fillable = ['name', 'stages', 'position', 'created_by'];

    protected $casts = ['stages' => 'array', 'position' => 'integer'];

    public function stage(?string $key): ?array
    {
        return collect($this->stages)->firstWhere('key', $key);
    }

    /** Where a task with no (or a removed) stage sits: the first open column, or the finish line when it is done. */
    public function fallback(bool $done): array
    {
        $stages = collect($this->stages);

        return $done ? $stages->firstWhere('done', true) : ($stages->firstWhere('done', false) ?? $stages->first());
    }

    public function doneStage(): array
    {
        return collect($this->stages)->firstWhere('done', true);
    }
}
