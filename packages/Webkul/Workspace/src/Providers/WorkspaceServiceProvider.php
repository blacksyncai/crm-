<?php

namespace Webkul\Workspace\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Admin\DataGrids\Mail\EmailDataGrid;
use Webkul\Admin\Repositories\NotificationRepository;
use Webkul\Email\Models\EmailProxy;
use Webkul\Workspace\Ai\Assistant;
use Webkul\Workspace\Console\AssetsCommand;
use Webkul\Workspace\Console\BlacksyncScanCommand;
use Webkul\Workspace\Console\ImportSnapshotCommand;
use Webkul\Workspace\Console\IndustriesCommand;
use Webkul\Workspace\Console\MailboxesCommand;
use Webkul\Workspace\Console\PlatformSyncCommand;
use Webkul\Workspace\Console\ProcessInboundEmailsCommand;
use Webkul\Workspace\Console\RemindCommand;
use Webkul\Workspace\Console\SyncCommand;
use Webkul\Workspace\DataGrids\PrivateEmailDataGrid;
use Webkul\Workspace\Exceptions\Handler;
use Webkul\Workspace\Http\Controllers\IngestionController;
use Webkul\Workspace\Http\Controllers\LandingController;
use Webkul\Workspace\Http\Controllers\McpController;
use Webkul\Workspace\Http\Controllers\NativeWebhookController;
use Webkul\Workspace\Http\Controllers\ParallelDialerController;
use Webkul\Workspace\Http\Controllers\StripeWebhookController;
use Webkul\Workspace\Http\Controllers\TelephonyController;
use Webkul\Workspace\Http\Middleware\ClerkSession;
use Webkul\Workspace\Http\Middleware\EmbeddedWorkspace;
use Webkul\Workspace\Http\Middleware\ResumeMcpApproval;
use Webkul\Workspace\Notifications\EventSubscriber;
use Webkul\Workspace\Platform\RecordObserver;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Repositories\SmartViewRepository;

class WorkspaceServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Keep product branding in this extension so upstream views remain upgradeable.
        config(['app.name' => config('workspace.brand.name', 'BlackSync CRM')]);
        $this->app->booted(function () {
            View::prependNamespace('admin', __DIR__.'/../Resources/views/admin');
            $this->app->bind(ExceptionHandler::class, Handler::class);
        });
        Route::middleware(['web', 'admin_locale', 'user'])
            ->prefix(config('app.admin_path').'/workspace')
            ->group(__DIR__.'/../Routes/web.php');

        Route::middleware(['web', 'admin_locale'])
            ->prefix(config('app.admin_path').'/workspace')
            ->group(__DIR__.'/../Routes/public.php');

        // The public website replaces Krayin's redirect-to-login at /, under the same route name.
        Route::get('/', LandingController::class)->middleware('web')->name('krayin.home');

        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'workspace');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'workspace');

        $this->app->bind(EmailDataGrid::class, PrivateEmailDataGrid::class);

        $this->configureMail();

        app('router')->pushMiddlewareToGroup('web', ClerkSession::class);

        Route::middleware(['api', 'throttle:120,1'])->post('/workspace-ingest/stripe/{id}', StripeWebhookController::class)->name('workspace.stripe.ingest');

        Route::middleware(['api', 'throttle:120,1'])->post('/workspace-ingest/native/{id}', NativeWebhookController::class)->name('workspace.native.ingest');

        Route::middleware(['api', 'throttle:60,1'])->post('/workspace-ingest/forms/{id}', [IngestionController::class, 'receive'])->name('workspace.ingest');

        Route::get('/.well-known/oauth-protected-resource', [McpController::class, 'protectedResource']);
        Route::get('/.well-known/oauth-protected-resource/mcp', [McpController::class, 'protectedResource']);
        Route::get('/.well-known/oauth-authorization-server', [McpController::class, 'metadata']);
        Route::post('/mcp', [McpController::class, 'handle'])->middleware('throttle:240,1');
        Route::match(['get', 'delete'], '/mcp', [McpController::class, 'stream']);
        Route::post('/workspace-mcp/oauth/register', [McpController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/workspace-mcp/oauth/token', [McpController::class, 'token'])->middleware('throttle:30,1');
        Route::post('/workspace-mcp/oauth/revoke', [McpController::class, 'revokeToken'])->middleware('throttle:30,1');
        // The approval page asks guests to sign in, then ResumeMcpApproval brings them back.
        Route::middleware(['web', 'admin_locale'])->prefix(config('app.admin_path').'/workspace/mcp')->group(function () {
            Route::get('authorize', [McpController::class, 'authorizeView'])->name('admin.workspace.mcp.authorize');
            Route::post('authorize', [McpController::class, 'authorizeAccept'])->middleware('user')->name('admin.workspace.mcp.accept');
        });
        $this->app['router']->pushMiddlewareToGroup('web', ResumeMcpApproval::class);
        $this->app['router']->pushMiddlewareToGroup('web', EmbeddedWorkspace::class);
        Route::get('/workspace-mcp/oauth/authorize', fn () => redirect()->to(route('admin.workspace.mcp.authorize').'?'.request()->getQueryString()))->middleware('web');
        Route::match(['get', 'post'], '/workspace-telephony/calls/{id}/{event}', [TelephonyController::class, 'callbackEvent'])->whereNumber('id')->middleware(['signed', 'throttle:120,1'])->name('workspace.telephony.callback');
        Route::match(['get', 'post'], '/workspace-telephony/inbound', [TelephonyController::class, 'incoming'])->middleware(['signed', 'throttle:120,1'])->name('workspace.telephony.inbound');
        Route::match(['get', 'post'], '/workspace-telephony/browser', [TelephonyController::class, 'browser'])->middleware(['signed', 'throttle:120,1'])->name('workspace.telephony.browser');

        Route::post('/workspace-telephony/parallel/{id}/{event}', [ParallelDialerController::class, 'callback'])->whereNumber('id')->middleware(['signed', 'throttle:600,1'])->name('workspace.parallel.callback');

        // Personal mailbox copies stay private even when opened through older mail routes.
        $this->app->booted(function () {
            EmailProxy::modelClass()::addGlobalScope('workspace_mailbox_owner', function ($query) {
                $user = auth()->guard('user')->user() ?? auth()->user();
                if (! $user) {
                    return;
                }
                $query->whereNotExists(function ($links) use ($user) {
                    $links->selectRaw('1')->from('workspace_mail_links')->join('workspace_connections', 'workspace_connections.id', '=', 'workspace_mail_links.connection_id')
                        ->whereColumn('workspace_mail_links.email_id', 'emails.id')->where('workspace_connections.user_id', '!=', $user->id);
                });
            });
        });

        // Model proxies resolve once every Concord module has booted.
        $this->app->booted(fn () => $this->app->make(EventSubscriber::class)->register());
        $this->app->booted(fn () => $this->app->make(RecordObserver::class)->register());

        if ($this->app->runningInConsole()) {
            $this->commands([
                ProcessInboundEmailsCommand::class,
                AssetsCommand::class,
                PlatformSyncCommand::class,
                IndustriesCommand::class,
                MailboxesCommand::class,
                SyncCommand::class,
                ImportSnapshotCommand::class,
                RemindCommand::class,
                BlacksyncScanCommand::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('workspace:assets --limit=40')->everyFiveMinutes()->withoutOverlapping();

            $schedule->command('workspace:platform-sync')->everyMinute()->withoutOverlapping();

            $schedule->command('workspace:industries')->everyFifteenMinutes()->withoutOverlapping();

            $schedule->command('workspace:mailboxes')->everyMinute()->withoutOverlapping();

            $schedule->command('workspace:sync --due')->everyFiveMinutes()->withoutOverlapping();

            $schedule->command('workspace:remind')->everyMinute()->withoutOverlapping();

            $schedule->command('workspace:blacksync-scan')->hourly()->withoutOverlapping();
        });

        View::composer('workspace::partials.record-avatar', function ($view) {
            $assets = app('workspace.asset_records');
            $view->with('wsAssetKeys', $assets->keys()->all());
            $view->with('wsAssetVersions', $assets->map(fn ($asset) => $asset->checksum ?? strtotime($asset->updated_at))->all());
        });

        View::composer(['workspace::contacts.index', 'workspace::opportunities.index', 'workspace::opportunities.list'], function ($view) {
            $repository = app(IndustryRepository::class);
            $view->with(['industries' => $repository->all()->sortBy('name'), 'industryAssignments' => $repository->assignmentMap()]);
        });

        View::composer(['workspace::layouts.app', 'workspace::leads.view'], function ($view) {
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
                'wsUnread' => $user ? app(NotificationRepository::class)->unreadCount($user->id) : 0,
                'wsAi' => app(Assistant::class)->available(),
            ]);
        });
    }

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->scoped('workspace.asset_records', fn () => DB::table('workspace_assets')->whereIn('status', ['ready', 'queued'])->whereNotNull('content')->get(['entity_type', 'entity_id', 'updated_at', 'checksum'])->keyBy(fn ($a) => $a->entity_type.':'.$a->entity_id));
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/workspace.php', 'workspace');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/menu.php', 'menu.admin');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/acl.php', 'acl');
    }

    /**
     * Use Resend's HTTPS transport so delivery works on every Railway plan.
     */
    protected function configureMail(): void
    {
        if (! ($key = config('workspace.resend.key')) || app()->runningUnitTests()) {
            return;
        }

        config([
            'mail.mailers.resend_api' => [
                'transport' => 'resend',
                'key' => $key,
            ],
            'mail.default' => 'resend_api',
        ]);
    }
}
