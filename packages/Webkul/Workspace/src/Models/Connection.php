<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\Connection as ConnectionContract;

class Connection extends Model implements ConnectionContract
{
    protected $table = 'workspace_connections';

    protected $fillable = ['kind', 'user_id', 'provider', 'address', 'credentials', 'data', 'status', 'synced_at'];

    protected $casts = ['credentials' => 'encrypted:array', 'data' => 'array', 'synced_at' => 'datetime'];

    protected $hidden = ['credentials'];
}
