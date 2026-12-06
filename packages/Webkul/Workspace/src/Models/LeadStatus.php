<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Webkul\Contact\Models\OrganizationProxy;
use Webkul\Workspace\Contracts\LeadStatus as LeadStatusContract;

class LeadStatus extends Model implements LeadStatusContract
{
    protected $table = 'workspace_lead_statuses';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'color',
        'sort_order',
    ];

    /**
     * The organizations (workspace leads) that carry this status.
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(
            OrganizationProxy::modelClass(),
            'workspace_organization_statuses',
            'lead_status_id',
            'organization_id'
        );
    }
}
