<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Contracts\SyncRun as SyncRunContract;

class SyncRun extends Model implements SyncRunContract
{
    protected $table = 'workspace_sync_runs';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'integration_id',
        'status',
        'is_incremental',
        'stats',
        'error',
        'started_at',
        'finished_at',
        'triggered_by',
    ];

    /**
     * Cast the attributes to their respective types.
     *
     * @var array
     */
    protected $casts = [
        'stats' => 'array',
        'is_incremental' => 'boolean',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /**
     * The integration that ran.
     */
    public function integration(): BelongsTo
    {
        return $this->belongsTo(IntegrationProxy::modelClass());
    }

    /**
     * The user who started the run, if any.
     */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'triggered_by');
    }

    /**
     * Records created and updated across every kind.
     */
    public function total(string $key): int
    {
        return (int) collect($this->stats ?? [])->sum(fn ($counts) => $counts[$key] ?? 0);
    }
}
