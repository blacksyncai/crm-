<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Platform\IntegrationHub;
use Webkul\Workspace\Tenancy\Tenancy;

class IntegrationHubController extends Controller
{
    public function index(IntegrationHub $hub)
    {
        $user = auth()->guard('user')->user();
        $cards = collect($hub->cards($user->id, bouncer()->hasPermission('workspace.settings'), app(Tenancy::class)->isMain()));

        return view('workspace::settings.integrations-hub', ['groups' => $cards->groupBy('group'), 'connected' => $cards->where('on', true)->count(), 'total' => $cards->count()]);
    }
}
