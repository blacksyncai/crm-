<?php

namespace Webkul\Workspace\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Repositories\SmartViewRepository;

class WorkspaceServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Route::middleware(['web', 'admin_locale', 'user'])
            ->prefix(config('app.admin_path').'/workspace')
            ->group(__DIR__.'/../Routes/web.php');

        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'workspace');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'workspace');

        View::composer('workspace::layouts.app', function ($view) {
            $user = auth()->guard('user')->user();

            $view->with([
                'wsInboxCount' => $user ? app(ActivityRepository::class)->getModel()->newQuery()
                    ->where('user_id', $user->id)
                    ->where('is_done', 0)
                    ->whereIn('type', ['call', 'meeting', 'lunch'])
                    ->where(fn ($query) => $query->whereNull('schedule_from')->orWhere('schedule_from', '<=', now()->endOfDay()))
                    ->count() : 0,
                'wsSmartViews' => $user ? app(SmartViewRepository::class)->forUser($user->id) : collect(),
                'wsStatuses' => app(LeadStatusRepository::class)->ordered(),
            ]);
        });
    }

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/menu.php', 'menu.admin');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/acl.php', 'acl');
    }
}
