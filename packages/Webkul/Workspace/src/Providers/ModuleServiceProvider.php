<?php

namespace Webkul\Workspace\Providers;

use Webkul\Core\Providers\BaseModuleServiceProvider;
use Webkul\Workspace\Models\LeadStatus;
use Webkul\Workspace\Models\SmartView;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected $models = [
        LeadStatus::class,
        SmartView::class,
    ];
}
