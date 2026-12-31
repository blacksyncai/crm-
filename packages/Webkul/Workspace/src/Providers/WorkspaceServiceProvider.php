<?php

namespace Webkul\Workspace\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Admin\DataGrids\Mail\EmailDataGrid;
use Webkul\Admin\Repositories\NotificationRepository;
use Webkul\Email\Models\EmailProxy;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Ai\Assistant;
use Webkul\Workspace\Console\AssetsCommand;
use Webkul\Workspace\Console\BlacksyncCallsCommand;
use Webkul\Workspace\Console\BlacksyncRecordingsCommand;
use Webkul\Workspace\Console\BlacksyncScanCommand;
use Webkul\Workspace\Console\DriveCommand;
use Webkul\Workspace\Console\HotFitsDigestCommand;
use Webkul\Workspace\Console\ImportEstateListCommand;
use Webkul\Workspace\Console\ImportSnapshotCommand;
use Webkul\Workspace\Console\IndustriesCommand;
use Webkul\Workspace\Console\LeadInsightsCommand;
use Webkul\Workspace\Console\MailboxesCommand;
use Webkul\Workspace\Console\NotifyFlaggedTasksCommand;
use Webkul\Workspace\Console\PlatformSyncCommand;
use Webkul\Workspace\Console\ProcessInboundEmailsCommand;
use Webkul\Workspace\Console\RemindCommand;
use Webkul\Workspace\Console\SalesCallsCommand;
use Webkul\Workspace\Console\SyncCommand;
use Webkul\Workspace\Console\TidyNamesCommand;
use Webkul\Workspace\Console\TimezoneCommand;
use Webkul\Workspace\DataGrids\PrivateEmailDataGrid;
use Webkul\Workspace\Exceptions\Handler;
use Webkul\Workspace\Http\Controllers\ApiController;
use Webkul\Workspace\Http\Controllers\BlacksyncApiController;
use Webkul\Workspace\Http\Controllers\IngestionController;
use Webkul\Workspace\Http\Controllers\LandingController;
use Webkul\Workspace\Http\Controllers\McpController;
use Webkul\Workspace\Http\Controllers\NativeWebhookController;
use Webkul\Workspace\Http\Controllers\ParallelDialerController;
use Webkul\Workspace\Http\Controllers\StripeWebhookController;
use Webkul\Workspace\Http\Controllers\TelephonyController;
use Webkul\Workspace\Http\Controllers\TwilioWebhookController;
use Webkul\Workspace\Http\Middleware\BlacksyncApiToken;
use Webkul\Workspace\Http\Middleware\ClerkSession;
use Webkul\Workspace\Http\Middleware\EmbeddedWorkspace;
use Webkul\Workspace\Http\Middleware\ResumeMcpApproval;
use Webkul\Workspace\Http\Middleware\UserTimezone;
use Webkul\Workspace\Models\InvitationProxy;
use Webkul\Workspace\Notifications\EventSubscriber;
use Webkul\Workspace\Platform\Nango;
use Webkul\Workspace\Platform\RecordObserver;
use Webkul\Workspace\Platform\Sequences;
use Webkul\Workspace\Platform\SyncHealth;
use Webkul\Workspace\RealEstate\Wholesaling;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Repositories\SmartViewRepository;
use Webkul\Workspace\Services\A2pRegistration;
use Webkul\Workspace\Tenancy\Tenancy;
use Webkul\Workspace\Tenancy\TenantRoute;
use Webkul\Workspace\Tenancy\TenantsCommand;
use Webkul\Workspace\Tenancy\TenantSession;
use Webkul\Workspace\Tenancy\TrialGate;

class WorkspaceServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Keep product branding in this extension so upstream views remain upgradeable.
        config(['app.name' => config('workspace.brand.name', 'BlackSync CRM')]);
        // About 10 requests a second per BlackSync AI token, as the calling app expects.
        RateLimiter::for('blacksync-api', fn ($request) => Limit::perMinute(600)->by('bsc:'.hash('sha256', (string) $request->bearerToken())));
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

        // crm.blacksync.ai/owner: short link to the owner console (sign-in and owner check happen there).
        Route::middleware('web')->get('owner', fn () => redirect()->route('admin.workspace.owner'))->name('workspace.owner.short');

        // The public website replaces Krayin's redirect-to-login at /, under the same route name.
        Route::get('/', LandingController::class)->middleware('web')->name('krayin.home');

        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'workspace');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'workspace');

        $this->app->bind(EmailDataGrid::class, PrivateEmailDataGrid::class);

        $this->configureMail();

        $this->bootTenancy();

        // The kernel re-syncs the router's groups when the priority changes, so set it first.
        $this->app->make(HttpKernel::class)->addToMiddlewarePriorityAfter(StartSession::class, TenantSession::class);
        app('router')->pushMiddlewareToGroup('web', TenantSession::class);
        app('router')->pushMiddlewareToGroup('web', TrialGate::class);

        app('router')->pushMiddlewareToGroup('web', ClerkSession::class);
        app('router')->pushMiddlewareToGroup('web', UserTimezone::class);

        // Stateless endpoints (MCP, OAuth token calls, webhooks): once for the main CRM, and
        // again under /t/{workspace} for each self-serve workspace.
        $this->statelessRoutes(true);
        Route::prefix('t/{workspaceTenant}')->where(['workspaceTenant' => '[a-z0-9-]{3,40}'])->middleware(TenantRoute::class)->group(fn () => $this->statelessRoutes(false));
        Route::get('/.well-known/oauth-protected-resource/t/{workspaceTenant}/mcp', [McpController::class, 'protectedResource'])->middleware(TenantRoute::class);
        Route::get('/.well-known/oauth-authorization-server/t/{workspaceTenant}', [McpController::class, 'metadata'])->middleware(TenantRoute::class);

        // The approval page asks guests to sign in, then ResumeMcpApproval brings them back.
        Route::middleware(['web', 'admin_locale'])->prefix(config('app.admin_path').'/workspace/mcp')->group(function () {
            Route::get('authorize', [McpController::class, 'authorizeView'])->name('admin.workspace.mcp.authorize');
            Route::post('authorize', [McpController::class, 'authorizeAccept'])->middleware('user')->name('admin.workspace.mcp.accept');
        });
        $this->app['router']->pushMiddlewareToGroup('web', ResumeMcpApproval::class);
        $this->app['router']->pushMiddlewareToGroup('web', EmbeddedWorkspace::class);
        Route::get('/workspace-mcp/oauth/authorize', fn () => redirect()->to(route('admin.workspace.mcp.authorize').'?'.request()->getQueryString()))->middleware('web');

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
                LeadInsightsCommand::class,
                AssetsCommand::class,
                PlatformSyncCommand::class,
                IndustriesCommand::class,
                MailboxesCommand::class,
                SyncCommand::class,
                ImportSnapshotCommand::class,
                RemindCommand::class,
                TenantsCommand::class,
                BlacksyncScanCommand::class,
                BlacksyncCallsCommand::class,
                SalesCallsCommand::class,
                BlacksyncRecordingsCommand::class,
                TimezoneCommand::class,
                TidyNamesCommand::class,
                ImportEstateListCommand::class,
                HotFitsDigestCommand::class,
                NotifyFlaggedTasksCommand::class,
                DriveCommand::class,
            ]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('workspace:assets --limit=40')->everyFiveMinutes()->withoutOverlapping();

            $schedule->command('workspace:platform-sync')->everyMinute()->withoutOverlapping();

            $schedule->command('workspace:industries')->everyFifteenMinutes()->withoutOverlapping();

            $schedule->command('workspace:mailboxes')->everyMinute()->withoutOverlapping();

            $schedule->command('workspace:sync --due')->everyFiveMinutes()->withoutOverlapping();
            // Google Drive lists (Sheets, CSV, Excel, Doc tables) that auto-sync into leads and contacts.
            $schedule->command('workspace:drive')->everyFiveMinutes()->withoutOverlapping();

            $schedule->command('workspace:remind')->everyMinute()->withoutOverlapping();
            // A2P registration moves slowly (days): read Twilio's status hourly and file the campaign once the brand is approved.
            // Both run in BlackSync's own workspace and in every client workspace, since each has its own Twilio and sequences.
            $everyWorkspace = function (callable $work) {
                $tenancy = app(Tenancy::class);
                rescue(fn () => $tenancy->run(null, $work), report: true);
                foreach (rescue(fn () => $tenancy->all(), collect(), true) as $tenant) {
                    if ($tenancy->usable($tenant)) {
                        rescue(fn () => $tenancy->run($tenant, $work), report: true);
                    }
                }
            };
            $schedule->call(fn () => $everyWorkspace(function () {
                if (DB::table('workspace_records')->where('kind', 'a2p_registration')->whereIn('status', ['in_review'])->exists()) {
                    app(A2pRegistration::class)->refresh();
                }
            }))->hourly()->name('workspace-a2p-refresh')->withoutOverlapping();
            // Follow-up sequences: send each due text, email or task.
            $schedule->call(fn () => $everyWorkspace(fn () => app(Sequences::class)->tick()))->everyMinute()->name('workspace-sequences')->withoutOverlapping();
            // Heartbeat for Settings → Sync status: proves the scheduler itself is running.
            $schedule->call(fn () => Cache::put(SyncHealth::BEAT, now()->toIso8601String(), 86400))->everyMinute()->name('workspace-heartbeat');

            // Website-form emails become leads; each lead's email memory, channel and stage suggestions stay fresh.
            $schedule->command('workspace:lead-insights --limit=100')->everyFiveMinutes()->withoutOverlapping();

            $schedule->command('workspace:blacksync-scan')->hourly()->withoutOverlapping();
            // One digest a day of companies that became a hot BlackSync fit (8am in the app's time zone, UTC).
            $schedule->command('workspace:hot-fits-digest')->dailyAt('08:00')->withoutOverlapping();

            // BlackSync AI calls made before a contact existed in the CRM (new calls arrive on their own).
            $schedule->command('workspace:blacksync-calls')->everyThirtyMinutes()->withoutOverlapping();
            // Fathom, Fireflies, Otter… recaps in the inbox become sales calls on their leads.
            $schedule->command('workspace:sales-calls')->everyFifteenMinutes()->withoutOverlapping();
            // Recording links for calls stored before blacksync.si sent them.
            $schedule->command('workspace:blacksync-recordings --limit=150')->everyTenMinutes()->withoutOverlapping();

            // The same routine work for every self-serve workspace, plus their trials and billing.
            foreach (['workspace:mailboxes' => 'everyMinute', 'workspace:remind' => 'everyMinute', 'workspace:platform-sync' => 'everyFiveMinutes', 'workspace:sync --due' => 'everyFiveMinutes', 'workspace:drive' => 'everyFiveMinutes', 'workspace:sales-calls' => 'everyFifteenMinutes'] as $command => $frequency) {
                $schedule->command('workspace:tenants run "'.$command.'"')->{$frequency}()->withoutOverlapping()->name('tenants '.$command);
            }
            $schedule->command('workspace:tenants billing')->hourly()->withoutOverlapping();
            $schedule->command('workspace:tenants run "workspace:hot-fits-digest"')->dailyAt('08:05')->withoutOverlapping()->name('tenants workspace:hot-fits-digest');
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
    /** Keeps the signed-in workspace on sessions, queued jobs and team changes. */
    protected function bootTenancy(): void
    {
        $tenancy = $this->app->make(Tenancy::class);
        // Wholesaling: a deal reaching Under contract starts its due-diligence clock.
        Event::listen('lead.update.after', fn ($lead) => rescue(fn () => Wholesaling::onDealUpdated($lead), null, false));
        Event::listen(Login::class, fn () => request()->hasSession() ? request()->session()->put(TenantSession::KEY, $tenancy->key()) : null);
        // Long-lived processes must never carry one request's workspace into the next.
        $this->app->terminating(fn () => $tenancy->activateMain());
        Event::listen(Logout::class, fn () => request()->hasSession() ? request()->session()->forget(TenantSession::KEY) : null);
        Queue::createPayloadUsing(fn () => ['workspace_tenant' => $tenancy->key()]);
        Event::listen(JobProcessing::class, function (JobProcessing $event) use ($tenancy) {
            $key = $event->job->payload()['workspace_tenant'] ?? Tenancy::MAIN;
            $tenant = $tenancy->find($key);
            abort_if($key !== Tenancy::MAIN && ! $tenant, 404, 'Workspace for this job no longer exists.');
            $tenancy->activate($tenant);
        });
        foreach ([JobProcessed::class, JobFailed::class, JobExceptionOccurred::class] as $event) {
            Event::listen($event, fn () => $tenancy->activateMain());
        }
        $this->app->booted(function () use ($tenancy) {
            $membership = function (string $email, ?string $was = null) use ($tenancy) {
                $tenant = $tenancy->current();
                if (! $tenant) {
                    return;
                }
                $email = mb_strtolower(trim($email));
                $existing = $tenancy->central()->table('workspace_tenant_members')->whereRaw('LOWER(email) = ?', [$email])->first();
                if ($existing && (int) $existing->tenant_id !== (int) $tenant->id) {
                    throw ValidationException::withMessages(['email' => 'This email already belongs to another BlackSync workspace.']);
                }
                if (! $existing && $tenancy->central()->table('users')->whereRaw('LOWER(email) = ?', [$email])->where('status', 1)->exists()) {
                    throw ValidationException::withMessages(['email' => 'This email is used by a BlackSync team account. Use a different email.']);
                }
                if ($was && mb_strtolower($was) !== $email) {
                    $tenancy->central()->table('workspace_tenant_members')->where('tenant_id', $tenant->id)->whereRaw('LOWER(email) = ?', [mb_strtolower($was)])->delete();
                }
                if (! $existing) {
                    $tenancy->central()->table('workspace_tenant_members')->insert(['tenant_id' => $tenant->id, 'email' => $email, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
                }
            };
            $users = UserProxy::modelClass();
            $users::saving(function ($user) use ($membership) {
                if ($user->isDirty('email') || ! $user->exists) {
                    $membership((string) $user->email, $user->exists ? $user->getOriginal('email') : null);
                }
            });
            $users::deleted(function ($user) use ($tenancy) {
                if ($tenant = $tenancy->current()) {
                    $tenancy->central()->table('workspace_tenant_members')->where('tenant_id', $tenant->id)->whereRaw('LOWER(email) = ?', [mb_strtolower($user->email)])->where('role', '!=', 'owner')->delete();
                }
            });
            InvitationProxy::modelClass()::creating(fn ($invitation) => $membership((string) $invitation->email));
        });
    }

    /** Routes reached without a browser session. Unnamed copies serve /t/{workspace}. */
    protected function statelessRoutes(bool $named): void
    {
        $name = fn ($route, string $as) => $named ? $route->name($as) : $route;
        $name(Route::middleware(['api', 'throttle:120,1'])->post('/workspace-ingest/stripe/{id}', StripeWebhookController::class), 'workspace.stripe.ingest');
        $name(Route::middleware(['api', 'throttle:120,1'])->post('/workspace-ingest/native/{id}', NativeWebhookController::class), 'workspace.native.ingest');
        $name(Route::middleware(['api', 'throttle:60,1'])->post('/workspace-ingest/forms/{id}', [IngestionController::class, 'receive']), 'workspace.ingest');
        Route::get('/.well-known/oauth-protected-resource', [McpController::class, 'protectedResource']);
        Route::get('/.well-known/oauth-protected-resource/mcp', [McpController::class, 'protectedResource']);
        Route::get('/.well-known/oauth-authorization-server', [McpController::class, 'metadata']);
        Route::post('/mcp', [McpController::class, 'handle'])->middleware('throttle:240,1');
        Route::match(['get', 'delete'], '/mcp', [McpController::class, 'stream']);
        if ($named) {
            // One host for every workspace: the token says which workspace it is.
            Route::prefix('api/blacksync/v1')->middleware([BlacksyncApiToken::class, 'throttle:blacksync-api'])->controller(BlacksyncApiController::class)->group(function () {
                Route::get('me', 'me');
                Route::get('persons', 'persons');
                Route::post('persons', 'storePerson');
                Route::patch('persons/{id}', 'updatePerson')->whereNumber('id');
                Route::get('tags', 'tags');
                Route::get('pipelines', 'pipelines');
                Route::put('pipelines/by-name', 'pipelineByName');
                Route::get('leads', 'leads');
                Route::post('leads', 'storeLead');
                Route::get('leads/{id}', 'lead')->whereNumber('id');
                Route::patch('leads/{id}', 'updateLead')->whereNumber('id');
                Route::get('activities', 'activities');
                Route::post('activities', 'storeActivity');
            });
        }
        Route::prefix('api/v1')->middleware('throttle:300,1')->group(function () {
            Route::get('me', [ApiController::class, 'me']);
            $api = fn (string $method, string $uri, string $action) => Route::{$method}($uri, ApiController::class)->defaults('action', $action);
            $api('get', 'pipelines', 'pipelines');
            $api('get', 'schema', 'schema');
            $api('get', 'team', 'team');
            foreach (['contacts', 'companies', 'opportunities'] as $resource) {
                $api('get', $resource, $resource.'.index');
                $api('post', $resource, $resource.'.store');
                $api('get', $resource.'/{id}', $resource.'.show')->whereNumber('id');
                $api('patch', $resource.'/{id}', $resource.'.update')->whereNumber('id');
            }
            $api('get', 'calls', 'calls.index');
            $api('post', 'calls', 'calls.store');
            $api('get', 'calls/{id}', 'calls.show')->where('id', '[^/]{1,150}');
            $api('get', 'radar', 'radar');
            $api('post', 'tasks', 'tasks.store');
            $api('post', 'notes', 'notes.store');
        });
        Route::post('/workspace-mcp/oauth/register', [McpController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/workspace-mcp/oauth/token', [McpController::class, 'token'])->middleware('throttle:30,1');
        Route::post('/workspace-mcp/oauth/revoke', [McpController::class, 'revokeToken'])->middleware('throttle:30,1');
        $name(Route::match(['get', 'post'], '/workspace-telephony/calls/{id}/{event}', [TelephonyController::class, 'callbackEvent'])->whereNumber('id')->middleware(['signed', 'throttle:120,1']), 'workspace.telephony.callback');
        $name(Route::match(['get', 'post'], '/workspace-telephony/inbound', [TelephonyController::class, 'incoming'])->middleware(['signed', 'throttle:120,1']), 'workspace.telephony.inbound');
        $name(Route::post('/workspace-twilio/inbound', [TwilioWebhookController::class, 'inbound'])->middleware(['signed', 'throttle:300,1']), 'workspace.twilio.inbound');
        $name(Route::post('/workspace-twilio/status/{id}', [TwilioWebhookController::class, 'status'])->whereNumber('id')->middleware(['signed', 'throttle:600,1']), 'workspace.twilio.status');
        $name(Route::match(['get', 'post'], '/workspace-telephony/browser', [TelephonyController::class, 'browser'])->middleware(['signed', 'throttle:120,1']), 'workspace.telephony.browser');
        $name(Route::post('/workspace-telephony/parallel/{id}/{event}', [ParallelDialerController::class, 'callback'])->whereNumber('id')->middleware(['signed', 'throttle:600,1']), 'workspace.parallel.callback');
    }

    public function register(): void
    {
        $this->app->singleton(Tenancy::class);
        $this->app->scoped(Nango::class);
        $this->app->make(Tenancy::class)->boot();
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
