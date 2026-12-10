<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\Industry as IndustryContract;

class Industry extends Model implements IndustryContract
{
    protected $table = 'workspace_industries';

    protected $fillable = ['name', 'normalized_name', 'classification_key'];
}
