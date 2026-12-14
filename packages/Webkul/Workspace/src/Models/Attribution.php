<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\Attribution as AttributionContract;

class Attribution extends Model implements AttributionContract
{
    protected $table = 'workspace_attribution_events';

    protected $guarded = ['id'];

    protected $casts = ['metadata' => 'encrypted:array', 'occurred_at' => 'datetime'];
}
