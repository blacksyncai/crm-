<?php

namespace Webkul\Workspace\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Workspace\Contracts\AcquisitionSource as AcquisitionSourceContract;

class AcquisitionSource extends Model implements AcquisitionSourceContract
{
    protected $table = 'workspace_acquisition_sources';

    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean'];
}
