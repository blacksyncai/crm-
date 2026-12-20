<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\Customer as CustomerContract;

class Customer extends Model implements CustomerContract
{
    protected $table = 'workspace_customers';

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'started_at' => 'datetime', 'renews_at' => 'date', 'mrr_minor' => 'integer'];
}
