<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Contracts\Integration as IntegrationContract;

class Integration extends Model implements IntegrationContract
{
    protected $table = 'workspace_integrations';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'provider',
        'name',
        'credentials',
        'auto_sync',
        'status',
        'last_error',
        'last_synced_at',
        'user_id',
        'created_by',
    ];

    /**
     * Credentials never leave the server.
     *
     * @var array
     */
    protected $hidden = [
        'credentials',
    ];

    /**
     * Cast the attributes to their respective types.
     *
     * @var array
     */
    protected $casts = [
        'credentials' => 'encrypted:array',
        'auto_sync' => 'boolean',
        'last_synced_at' => 'datetime',
    ];

    /**
     * The user who owns synced records that have no matching owner.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass());
    }

    /**
     * The user who connected the integration.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(UserProxy::modelClass(), 'created_by');
    }

    /**
     * Sync runs, newest first.
     */
    public function runs(): HasMany
    {
        return $this->hasMany(SyncRunProxy::modelClass())->latest('id');
    }

    /**
     * Whether a sync is queued or running.
     */
    public function isBusy(): bool
    {
        return in_array($this->status, ['queued', 'running']);
    }
}
