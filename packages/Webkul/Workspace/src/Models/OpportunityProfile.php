<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\OpportunityProfile as OpportunityProfileContract;

class OpportunityProfile extends Model implements OpportunityProfileContract
{
    protected $table = 'workspace_opportunity_profiles';

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'recurring_start_at' => 'date'];
}
