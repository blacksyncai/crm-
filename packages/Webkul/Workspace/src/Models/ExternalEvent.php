<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\ExternalEvent as ExternalEventContract;

class ExternalEvent extends Model implements ExternalEventContract
{
    protected $table = 'workspace_external_events';

    protected $guarded = ['id'];

    protected $casts = ['payload' => 'encrypted:array', 'received_at' => 'datetime', 'processed_at' => 'datetime', 'available_at' => 'datetime'];
}
