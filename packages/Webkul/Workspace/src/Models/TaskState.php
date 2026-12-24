<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Contracts\TaskState as TaskStateContract;

class TaskState extends Model implements TaskStateContract
{
    /** Board columns, in order. */
    public const STATUSES = ['todo' => 'To do', 'in_progress' => 'In progress', 'review' => 'In review', 'done' => 'Done'];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];

    /** Points a task is worth by default, by priority. */
    public const DEFAULT_POINTS = ['low' => 5, 'normal' => 10, 'high' => 20, 'urgent' => 30];

    /** Extra share of points for finishing by the due date. */
    public const ON_TIME_BONUS = 0.2;

    protected $table = 'workspace_task_states';

    protected $fillable = ['activity_id', 'status', 'pipeline_id', 'stage', 'priority', 'points', 'position', 'points_awarded', 'awarded_to', 'completed_by', 'completed_at', 'created_by'];

    protected $casts = ['pipeline_id' => 'integer', 'points' => 'integer', 'position' => 'integer', 'points_awarded' => 'integer', 'completed_at' => 'datetime'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(ActivityProxy::modelClass(), 'activity_id');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'completed_by');
    }
}
