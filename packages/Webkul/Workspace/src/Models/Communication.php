<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\Communication as CommunicationContract;

class Communication extends Model implements CommunicationContract
{
    protected $table = 'workspace_communications';

    protected $fillable = ['organization_id', 'user_id', 'connection_id', 'kind', 'direction', 'status', 'remote_id', 'request_key', 'from_number', 'to_number', 'body', 'data'];

    protected $casts = ['data' => 'array'];
}
