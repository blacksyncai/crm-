<?php

namespace Webkul\Workspace\Providers;

use Webkul\Core\Providers\BaseModuleServiceProvider;
use Webkul\Workspace\Models\AiBrief;
use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Models\Invitation;
use Webkul\Workspace\Models\LeadStatus;
use Webkul\Workspace\Models\NotificationSetting;
use Webkul\Workspace\Models\SmartView;
use Webkul\Workspace\Models\SyncLink;
use Webkul\Workspace\Models\SyncRun;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected $models = [
        LeadStatus::class,
        SmartView::class,
        Integration::class,
        SyncRun::class,
        SyncLink::class,
        Invitation::class,
        NotificationSetting::class,
        AiBrief::class,
    ];
}
