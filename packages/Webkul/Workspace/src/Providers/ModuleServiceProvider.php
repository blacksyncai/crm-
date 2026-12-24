<?php

namespace Webkul\Workspace\Providers;

use Webkul\Core\Providers\BaseModuleServiceProvider;
use Webkul\Workspace\Models\AcquisitionSource;
use Webkul\Workspace\Models\AiBrief;
use Webkul\Workspace\Models\Attribution;
use Webkul\Workspace\Models\BlacksyncFit;
use Webkul\Workspace\Models\Communication;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\Customer;
use Webkul\Workspace\Models\ExternalEvent;
use Webkul\Workspace\Models\Industry;
use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Models\Invitation;
use Webkul\Workspace\Models\LeadProfile;
use Webkul\Workspace\Models\LeadStatus;
use Webkul\Workspace\Models\MailLink;
use Webkul\Workspace\Models\NotificationSetting;
use Webkul\Workspace\Models\OpportunityProfile;
use Webkul\Workspace\Models\Receipt;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Models\SmartView;
use Webkul\Workspace\Models\Subscription;
use Webkul\Workspace\Models\SyncLink;
use Webkul\Workspace\Models\SyncRun;
use Webkul\Workspace\Models\TaskPipeline;
use Webkul\Workspace\Models\TaskState;

class ModuleServiceProvider extends BaseModuleServiceProvider
{
    protected $models = [
        Customer::class,
        Subscription::class,
        Receipt::class,

        AcquisitionSource::class,
        LeadProfile::class,
        Attribution::class,
        ExternalEvent::class,
        OpportunityProfile::class,

        Industry::class,
        TaskState::class,
        TaskPipeline::class,
        Record::class,
        Connection::class,
        Communication::class,
        MailLink::class,
        LeadStatus::class,
        SmartView::class,
        Integration::class,
        SyncRun::class,
        SyncLink::class,
        Invitation::class,
        NotificationSetting::class,
        AiBrief::class,
        BlacksyncFit::class,
    ];
}
