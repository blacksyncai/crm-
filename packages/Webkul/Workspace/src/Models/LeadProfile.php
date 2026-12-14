<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\LeadProfile as LeadProfileContract;

class LeadProfile extends Model implements LeadProfileContract
{
    protected $table = 'workspace_lead_profiles';

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'acquired_at' => 'datetime', 'next_follow_up_at' => 'datetime', 'last_contact_at' => 'datetime'];
}
