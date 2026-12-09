<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Contact\Models\OrganizationProxy;
use Webkul\Workspace\Contracts\Record as RecordContract;

class Record extends Model implements RecordContract
{
    protected $table = 'workspace_records';

    protected $fillable = ['kind', 'organization_id', 'user_id', 'title', 'status', 'due_at', 'data', 'external_key'];

    protected $casts = ['data' => 'array', 'due_at' => 'datetime'];

    public function organization()
    {
        return $this->belongsTo(OrganizationProxy::modelClass());
    }
}
