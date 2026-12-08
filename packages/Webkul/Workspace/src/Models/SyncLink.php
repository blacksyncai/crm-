<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\SyncLink as SyncLinkContract;

class SyncLink extends Model implements SyncLinkContract
{
    protected $table = 'workspace_sync_links';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'integration_id',
        'external_type',
        'external_id',
        'entity_type',
        'entity_id',
    ];
}
