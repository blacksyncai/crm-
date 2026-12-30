<?php

use Illuminate\Support\Facades\Route;
use Webkul\Workspace\Http\Controllers\ActivityController;
use Webkul\Workspace\Http\Controllers\AgentController;
use Webkul\Workspace\Http\Controllers\AiController;
use Webkul\Workspace\Http\Controllers\AssetController;
use Webkul\Workspace\Http\Controllers\BlacksyncTokenController;
use Webkul\Workspace\Http\Controllers\BulkLeadController;
use Webkul\Workspace\Http\Controllers\CalComController;
use Webkul\Workspace\Http\Controllers\CalendarAppsController;
use Webkul\Workspace\Http\Controllers\CalendarController;
use Webkul\Workspace\Http\Controllers\CallOutcomeController;
use Webkul\Workspace\Http\Controllers\ClerkController;
use Webkul\Workspace\Http\Controllers\CommunicationCenterController;
use Webkul\Workspace\Http\Controllers\ContactController;
use Webkul\Workspace\Http\Controllers\ConversationController;
use Webkul\Workspace\Http\Controllers\CustomerController;
use Webkul\Workspace\Http\Controllers\EmailController;
use Webkul\Workspace\Http\Controllers\IndustryController;
use Webkul\Workspace\Http\Controllers\IntelligentListController;
use Webkul\Workspace\Http\Controllers\LandController;
use Webkul\Workspace\Http\Controllers\LeadController;
use Webkul\Workspace\Http\Controllers\LeadDocumentController;
use Webkul\Workspace\Http\Controllers\MailboxController;
use Webkul\Workspace\Http\Controllers\McpController;
use Webkul\Workspace\Http\Controllers\NativeAccountController;
use Webkul\Workspace\Http\Controllers\NotificationController;
use Webkul\Workspace\Http\Controllers\OperationsController;
use Webkul\Workspace\Http\Controllers\OpportunityAgentController;
use Webkul\Workspace\Http\Controllers\OpportunityController;
use Webkul\Workspace\Http\Controllers\OpportunityProfileController;
use Webkul\Workspace\Http\Controllers\ParallelDialerController;
use Webkul\Workspace\Http\Controllers\PhoneController;
use Webkul\Workspace\Http\Controllers\PipelineController;
use Webkul\Workspace\Http\Controllers\PlatformController;
use Webkul\Workspace\Http\Controllers\PreferencesController;
use Webkul\Workspace\Http\Controllers\RealEstateController;
use Webkul\Workspace\Http\Controllers\ReportController;
use Webkul\Workspace\Http\Controllers\SearchController;
use Webkul\Workspace\Http\Controllers\SequenceController;
use Webkul\Workspace\Http\Controllers\Settings\ApiKeysController;
use Webkul\Workspace\Http\Controllers\Settings\GoogleDriveController;
use Webkul\Workspace\Http\Controllers\Settings\IntegrationController;
use Webkul\Workspace\Http\Controllers\Settings\IntegrationHubController;
use Webkul\Workspace\Http\Controllers\Settings\NangoController;
use Webkul\Workspace\Http\Controllers\Settings\NotificationSettingsController;
use Webkul\Workspace\Http\Controllers\Settings\PhoneNumberController;
use Webkul\Workspace\Http\Controllers\Settings\SettingsController;
use Webkul\Workspace\Http\Controllers\Settings\TeamController;
use Webkul\Workspace\Http\Controllers\Settings\TextingController;
use Webkul\Workspace\Http\Controllers\SmartViewController;
use Webkul\Workspace\Http\Controllers\StageSuggestionController;
use Webkul\Workspace\Http\Controllers\TaskController;
use Webkul\Workspace\Http\Controllers\TelephonyController;
use Webkul\Workspace\Http\Controllers\WholesaleController;
use Webkul\Workspace\Platform\Appearance;
use Webkul\Workspace\Tenancy\BillingController;
use Webkul\Workspace\Tenancy\OwnerController;

Route::get('', [CommunicationCenterController::class, 'index'])->name('admin.workspace.inbox.index');

Route::get('parallel-dialer', [ParallelDialerController::class, 'index'])->name('admin.workspace.parallel.index');
Route::post('parallel-dialer', [ParallelDialerController::class, 'store'])->name('admin.workspace.parallel.store');
Route::get('parallel-dialer/{id}', [ParallelDialerController::class, 'show'])->whereNumber('id')->name('admin.workspace.parallel.show');
Route::delete('parallel-dialer/{id}', [ParallelDialerController::class, 'stop'])->whereNumber('id')->name('admin.workspace.parallel.stop');

Route::get('pipelines', [PipelineController::class, 'index'])->name('admin.workspace.pipelines.index');
Route::controller(SequenceController::class)->prefix('follow-ups')->group(function () {
    Route::get('/', 'index')->name('admin.workspace.sequences.index');
    Route::post('/', 'save')->name('admin.workspace.sequences.store');
    Route::put('{id}', 'save')->whereNumber('id')->name('admin.workspace.sequences.update');
    Route::post('{id}/status', 'status')->whereNumber('id')->name('admin.workspace.sequences.status');
    Route::delete('{id}', 'destroy')->whereNumber('id')->name('admin.workspace.sequences.delete');
    Route::post('leads/{organizationId}', 'enroll')->whereNumber('organizationId')->middleware('throttle:60,1')->name('admin.workspace.sequences.enroll');
    Route::post('runs/{runId}/stop', 'stop')->whereNumber('runId')->name('admin.workspace.sequences.stop');
});
Route::post('pipelines', [PipelineController::class, 'save'])->name('admin.workspace.pipelines.store');
Route::put('pipelines/{id}', [PipelineController::class, 'save'])->whereNumber('id')->name('admin.workspace.pipelines.update');
Route::post('pipelines/rules', [PipelineController::class, 'storeRule'])->name('admin.workspace.pipelines.rules.store');
Route::post('pipelines/rules/{id}/toggle', [PipelineController::class, 'toggleRule'])->whereNumber('id')->name('admin.workspace.pipelines.rules.toggle');
Route::delete('pipelines/rules/{id}', [PipelineController::class, 'deleteRule'])->whereNumber('id')->name('admin.workspace.pipelines.rules.delete');

Route::get('search', SearchController::class)->name('admin.workspace.search');

Route::controller(StageSuggestionController::class)->prefix('opportunities/suggestions')->group(function () {
    Route::get('', 'index')->name('admin.workspace.opportunities.suggestions');
    Route::post('', 'apply')->name('admin.workspace.opportunities.suggestions.apply');
    Route::post('{id}/dismiss', 'dismiss')->whereNumber('id')->name('admin.workspace.opportunities.suggestions.dismiss');
});

Route::controller(OpportunityController::class)->prefix('opportunities')->group(function () {
    Route::get('', 'index')->name('admin.workspace.opportunities.index');

    Route::get('list', 'list')->name('admin.workspace.opportunities.list');

    Route::put('{id}/stage', 'updateStage')->name('admin.workspace.opportunities.stage');
    Route::put('{id}/move-to', 'moveTo')->whereNumber('id')->name('admin.workspace.opportunities.move_to');
    Route::post('{id}/inbound', 'inbound')->whereNumber('id')->name('admin.workspace.opportunities.inbound');
    Route::post('inbound/bring', 'bringInbound')->name('admin.workspace.opportunities.inbound.bring');
});

Route::controller(LeadController::class)->prefix('leads')->group(function () {
    Route::get('', 'index')->name('admin.workspace.leads.index');

    Route::post('', 'store')->name('admin.workspace.leads.store');

    Route::post('mass-status', 'massStatus')->name('admin.workspace.leads.mass_status');

    Route::get('export.csv', 'export')->name('admin.workspace.leads.export');

    Route::get('{id}', 'view')->whereNumber('id')->name('admin.workspace.leads.view');

    Route::put('{id}/status', 'updateStatus')->name('admin.workspace.leads.status');
});

Route::post('leads/{id}/emails', [EmailController::class, 'send'])->name('admin.workspace.leads.email');

Route::post('agent/brief', [AgentController::class, 'brief'])->middleware('throttle:30,1')->name('admin.workspace.agent.brief');
Route::post('agent/ask', [AgentController::class, 'ask'])->middleware('throttle:30,1')->name('admin.workspace.agent.ask');
Route::post('agent/stream', [AgentController::class, 'stream'])->middleware('throttle:30,1')->name('admin.workspace.agent.stream');
Route::post('preferences/timezone', [PreferencesController::class, 'timezone'])->middleware('throttle:20,1')->name('admin.workspace.preferences.timezone');
Route::post('agent/transcribe', [AgentController::class, 'transcribe'])->middleware('throttle:20,1')->name('admin.workspace.agent.transcribe');
Route::post('agent/act', [AgentController::class, 'act'])->middleware('throttle:30,1')->name('admin.workspace.agent.act');
Route::post('agent/pilot', [AgentController::class, 'pilot'])->middleware('throttle:60,1')->name('admin.workspace.agent.pilot');
Route::post('agent/pilot/stream', [AgentController::class, 'pilotStream'])->middleware('throttle:60,1')->name('admin.workspace.agent.pilot.stream');
Route::post('agent/pilot/apply', [AgentController::class, 'pilotApply'])->middleware('throttle:30,1')->name('admin.workspace.agent.pilot.apply');
Route::post('agent/pilot/undo', [AgentController::class, 'pilotUndo'])->middleware('throttle:30,1')->name('admin.workspace.agent.pilot.undo');
Route::post('agent/speak', [AgentController::class, 'speak'])->middleware('throttle:150,1')->name('admin.workspace.agent.speak');

Route::controller(AiController::class)->prefix('ai')->group(function () {
    Route::post('leads/{id}/brief', 'brief')->name('admin.workspace.ai.brief');

    Route::post('leads/{id}/draft-email', 'draftEmail')->name('admin.workspace.ai.draft');

    Route::post('rewrite', 'rewrite')->name('admin.workspace.ai.rewrite');
});

Route::get('contacts', [ContactController::class, 'index'])->name('admin.workspace.contacts.index');

Route::controller(TaskController::class)->prefix('tasks')->group(function () {
    Route::get('', 'index')->name('admin.workspace.tasks.index');
    Route::get('board', 'board')->name('admin.workspace.tasks.board');
    Route::get('clients', 'clients')->name('admin.workspace.tasks.clients');
    Route::post('', 'store')->name('admin.workspace.tasks.store');
    Route::put('{id}', 'update')->whereNumber('id')->name('admin.workspace.tasks.update');
    Route::put('{id}/move', 'move')->whereNumber('id')->name('admin.workspace.tasks.move');
    Route::delete('{id}', 'destroy')->whereNumber('id')->name('admin.workspace.tasks.delete');
    Route::get('{id}/details', 'details')->whereNumber('id')->name('admin.workspace.tasks.details');
    Route::post('{id}/items', 'addItem')->whereNumber('id')->name('admin.workspace.tasks.items.store');
    Route::put('items/{itemId}', 'updateItem')->whereNumber('itemId')->name('admin.workspace.tasks.items.update');
    Route::post('{id}/comments', 'addComment')->whereNumber('id')->middleware('throttle:60,1')->name('admin.workspace.tasks.comments.store');
    Route::post('pipelines', 'storePipeline')->name('admin.workspace.tasks.pipelines.store');
    Route::put('pipelines/{id}', 'updatePipeline')->whereNumber('id')->name('admin.workspace.tasks.pipelines.update');
    Route::delete('pipelines/{id}', 'destroyPipeline')->whereNumber('id')->name('admin.workspace.tasks.pipelines.delete');
});

Route::controller(ActivityController::class)->prefix('activities')->group(function () {
    Route::get('', 'index')->name('admin.workspace.activities.index');

    Route::post('', 'store')->name('admin.workspace.activities.store');

    Route::put('{id}/complete', 'complete')->name('admin.workspace.activities.complete');

    Route::put('{id}/snooze', 'snooze')->name('admin.workspace.activities.snooze');
});

Route::controller(ConversationController::class)->prefix('conversations')->group(function () {
    Route::get('', 'index')->name('admin.workspace.conversations.index');

    Route::put('{id}/read', 'markRead')->name('admin.workspace.conversations.read');
    Route::post('sales-calls', 'storeSalesCall')->name('admin.workspace.sales_calls.store');
    Route::put('sales-calls/{id}', 'updateSalesCall')->whereNumber('id')->name('admin.workspace.sales_calls.update');
    Route::post('sales-calls/{id}/score', 'rescoreSalesCall')->whereNumber('id')->name('admin.workspace.sales_calls.score');
    Route::post('sales-calls/{id}/follow-up', 'draftSalesFollowUp')->whereNumber('id')->name('admin.workspace.sales_calls.follow_up');
    Route::post('sales-calls/{id}/to-drafts', 'salesFollowUpToDrafts')->whereNumber('id')->name('admin.workspace.sales_calls.to_drafts');
});

Route::get('reports', [ReportController::class, 'index'])->name('admin.workspace.reports.index');

Route::controller(IntelligentListController::class)->prefix('intelligent-lists')->group(function () {
    Route::get('', 'index')->name('admin.workspace.intelligent.index');
    Route::post('', 'save')->name('admin.workspace.intelligent.save');
    Route::post('suggest', 'suggest')->middleware('throttle:12,1')->name('admin.workspace.intelligent.suggest');
});

Route::controller(SmartViewController::class)->prefix('smart-views')->group(function () {
    Route::post('', 'store')->name('admin.workspace.smart_views.store');

    Route::delete('{id}', 'destroy')->name('admin.workspace.smart_views.delete');
});

Route::controller(NotificationController::class)->prefix('notifications')->group(function () {
    Route::get('', 'index')->name('admin.workspace.notifications.index');

    Route::get('count', 'count')->name('admin.workspace.notifications.count');

    Route::post('read-all', 'readAll')->name('admin.workspace.notifications.read_all');

    Route::match(['get', 'post'], '{id}/read', 'read')->whereNumber('id')->name('admin.workspace.notifications.read');
});

Route::prefix('settings')->group(function () {
    Route::get('', [SettingsController::class, 'index'])->name('admin.workspace.settings.index');

    Route::get('general', [SettingsController::class, 'general'])->name('admin.workspace.settings.general');

    Route::post('general/test-email', [SettingsController::class, 'testEmail'])->name('admin.workspace.settings.test_email');

    Route::get('blacksync-ai', [BlacksyncTokenController::class, 'index'])->name('admin.workspace.blacksync_ai.index');

    Route::get('platform', [BlacksyncTokenController::class, 'platform'])->name('admin.workspace.platform_admin');

    Route::delete('blacksync-ai', [BlacksyncTokenController::class, 'disconnect'])->name('admin.workspace.blacksync_tokens.disconnect');

    Route::post('integrations/blacksync-ai/tokens', [BlacksyncTokenController::class, 'store'])->name('admin.workspace.blacksync_tokens.store');

    Route::delete('integrations/blacksync-ai/tokens/{id}', [BlacksyncTokenController::class, 'destroy'])->whereNumber('id')->name('admin.workspace.blacksync_tokens.delete');

    Route::controller(IntegrationController::class)->prefix('integrations')->group(function () {
        Route::get('', 'index')->name('admin.workspace.settings.integrations.index');

        Route::get('status', 'status')->name('admin.workspace.settings.integrations.status');

        Route::post('', 'store')->name('admin.workspace.settings.integrations.store');

        Route::put('{id}', 'update')->name('admin.workspace.settings.integrations.update');

        Route::delete('{id}', 'destroy')->name('admin.workspace.settings.integrations.delete');

        Route::post('{id}/sync', 'sync')->name('admin.workspace.settings.integrations.sync');
    });

    Route::controller(TeamController::class)->prefix('team')->group(function () {
        Route::get('', 'index')->name('admin.workspace.settings.team.index');

        Route::post('invitations', 'invite')->name('admin.workspace.settings.team.invite');

        Route::post('invitations/{id}/resend', [TeamController::class, 'resend'])->name('admin.workspace.settings.team.resend');

        Route::post('invitations/{id}/link', 'link')->name('admin.workspace.settings.team.link');

        Route::delete('invitations/{id}', 'revoke')->name('admin.workspace.settings.team.revoke');

        Route::put('members/{id}', 'update')->name('admin.workspace.settings.team.update');
    });

    Route::controller(NotificationSettingsController::class)->prefix('notifications')->group(function () {
        Route::get('', 'edit')->name('admin.workspace.settings.notifications.edit');

        Route::put('', 'update')->name('admin.workspace.settings.notifications.update');
    });
});

Route::get('records/{kind}', [PlatformController::class, 'index'])->name('admin.workspace.platform.index');
Route::post('records/{kind}', [PlatformController::class, 'store'])->name('admin.workspace.platform.store');
Route::put('record/{id}', [PlatformController::class, 'update'])->whereNumber('id')->name('admin.workspace.platform.update');
Route::put('leads/{id}/labels', [PlatformController::class, 'labels'])->whereNumber('id')->name('admin.workspace.leads.labels');
Route::post('workflows/{id}/enroll', [PlatformController::class, 'enroll'])->whereNumber('id')->name('admin.workspace.workflows.enroll');
Route::controller(PhoneController::class)->prefix('phone')->group(function () {
    Route::get('state', 'state')->name('admin.workspace.phone.state');
    Route::get('caller', 'caller')->middleware('throttle:60,1')->name('admin.workspace.phone.caller');
    Route::post('preferences', 'preferences')->name('admin.workspace.phone.preferences');
    Route::post('token', 'token')->middleware('throttle:20,1')->name('admin.workspace.phone.token');
    Route::post('dial', 'dial')->middleware('throttle:30,1')->name('admin.workspace.phone.dial');
});
Route::post('leads/{id}/communicate', [TelephonyController::class, 'send'])->whereNumber('id')->name('admin.workspace.communications.send');
Route::post('calls/{id}/transcript', [TelephonyController::class, 'transcript'])->whereNumber('id')->name('admin.workspace.communications.transcript');
Route::post('calls/{id}/outcome', [CallOutcomeController::class, 'update'])->whereNumber('id')->name('admin.workspace.calls.outcome');
Route::get('calls/{id}/recording', [CallOutcomeController::class, 'recording'])->whereNumber('id')->name('admin.workspace.calls.recording');
Route::post('calls/{kind}/{id}/notes', [CallOutcomeController::class, 'notes'])->whereIn('kind', ['activity', 'communication'])->whereNumber('id')->name('admin.workspace.calls.notes');
Route::get('calls/recent-outcome', [CallOutcomeController::class, 'recent'])->name('admin.workspace.calls.recent');
Route::get('settings/phone-numbers', [PhoneNumberController::class, 'index'])->name('admin.workspace.phone_numbers.index');
Route::controller(TextingController::class)->prefix('settings/texting')->group(function () {
    Route::get('/', 'index')->name('admin.workspace.texting.index');
    Route::post('connect', 'connect')->middleware('throttle:10,1')->name('admin.workspace.texting.connect');
    Route::post('disconnect', 'disconnect')->name('admin.workspace.texting.disconnect');
    Route::post('number', 'number')->middleware('throttle:10,1')->name('admin.workspace.texting.number');
    Route::post('test', 'test')->middleware('throttle:5,1')->name('admin.workspace.texting.test');
    Route::post('registration', 'save')->middleware('throttle:60,1')->name('admin.workspace.texting.save');
    Route::post('registration/draft', 'draft')->name('admin.workspace.texting.draft');
    Route::post('registration/submit', 'submit')->middleware('throttle:5,1')->name('admin.workspace.texting.submit');
    Route::post('registration/refresh', 'refresh')->middleware('throttle:10,1')->name('admin.workspace.texting.refresh');
    Route::post('registration/reopen', 'reopen')->name('admin.workspace.texting.reopen');
    Route::post('automations', 'automations')->name('admin.workspace.texting.automations');
    Route::post('templates', 'storeTemplate')->name('admin.workspace.texting.templates.store');
    Route::delete('templates/{id}', 'deleteTemplate')->whereNumber('id')->name('admin.workspace.texting.templates.delete');
});
Route::post('settings/phone-numbers/select', [PhoneNumberController::class, 'select'])->name('admin.workspace.phone_numbers.select');
Route::post('settings/phone-numbers/buy', [PhoneNumberController::class, 'buy'])->middleware('throttle:10,1')->name('admin.workspace.phone_numbers.buy');
Route::get('settings/connections', [MailboxController::class, 'index'])->name('admin.workspace.mailboxes.index');
Route::get('settings/calendar-apps', [CalendarAppsController::class, 'index'])->name('admin.workspace.calendar_apps.index');
Route::post('settings/calendly', [CalendarAppsController::class, 'connectCalendly'])->middleware('throttle:10,1')->name('admin.workspace.calendly.connect');
Route::post('settings/calendly/sync', [CalendarAppsController::class, 'syncCalendly'])->name('admin.workspace.calendly.sync');
Route::delete('settings/calendly', [CalendarAppsController::class, 'disconnectCalendly'])->name('admin.workspace.calendly.disconnect');
Route::get('leads/{id}/booking', [CalendarAppsController::class, 'options'])->whereNumber('id')->name('admin.workspace.booking.options');
Route::get('booking/slots', [CalendarAppsController::class, 'slots'])->middleware('throttle:60,1')->name('admin.workspace.booking.slots');
Route::post('leads/{id}/booking', [CalendarAppsController::class, 'book'])->whereNumber('id')->middleware('throttle:10,1')->name('admin.workspace.booking.book');
Route::post('settings/cal-com', [CalComController::class, 'connect'])->name('admin.workspace.calcom.connect');
Route::post('settings/cal-com/sync', [CalComController::class, 'sync'])->name('admin.workspace.calcom.sync');
Route::delete('settings/cal-com', [CalComController::class, 'disconnect'])->name('admin.workspace.calcom.disconnect');
Route::put('settings/providers/{provider}', [MailboxController::class, 'settings'])->name('admin.workspace.providers.update');
Route::get('mailboxes/{provider}/connect', [MailboxController::class, 'connect'])->name('admin.workspace.mailboxes.connect');
Route::get('mailboxes/{provider}/callback', [MailboxController::class, 'callback'])->name('admin.workspace.mailboxes.callback');
Route::post('mailboxes/{id}/sync', [MailboxController::class, 'sync'])->whereNumber('id')->name('admin.workspace.mailboxes.sync');
Route::delete('mailboxes/{id}', [MailboxController::class, 'destroy'])->whereNumber('id')->name('admin.workspace.mailboxes.delete');
Route::get('settings/ai-connections', [McpController::class, 'index'])->name('admin.workspace.mcp.index');
Route::post('settings/ai-connections', [McpController::class, 'createKey'])->name('admin.workspace.mcp.create');
Route::delete('settings/ai-connections/{id}', [McpController::class, 'revoke'])->whereNumber('id')->name('admin.workspace.mcp.revoke');
Route::put('settings/ai-connections/{id}/access', [McpController::class, 'updateAccess'])->whereNumber('id')->name('admin.workspace.mcp.access');

Route::post('leads/{id}/blacksync-calls', [LeadController::class, 'blacksyncCalls'])->whereNumber('id')->middleware('throttle:20,1')->name('admin.workspace.leads.blacksync_calls');
Route::post('leads/{id}/important', [PlatformController::class, 'important'])->whereNumber('id')->name('admin.workspace.leads.important');

Route::controller(OpportunityAgentController::class)->prefix('blacksync')->group(function () {
    Route::get('', 'index')->name('admin.workspace.blacksync.index');

    Route::post('scan', 'scan')->name('admin.workspace.blacksync.scan');

    Route::post('{id}/analyze', 'analyze')->whereNumber('id')->name('admin.workspace.blacksync.analyze');
});

Route::get('settings/authentication', [ClerkController::class, 'settings'])->name('admin.workspace.clerk.settings');

Route::controller(IndustryController::class)->prefix('industries')->group(function () {
    Route::get('', 'index')->name('admin.workspace.industries.index');
    Route::post('', 'store')->name('admin.workspace.industries.store');
    Route::post('bulk', 'bulk')->name('admin.workspace.industries.bulk');
    Route::post('classify', 'classify')->name('admin.workspace.industries.classify');
    Route::get('{id}', 'show')->where('id', '[0-9]+|unclassified')->name('admin.workspace.industries.show');
    Route::put('{id}', 'update')->whereNumber('id')->name('admin.workspace.industries.update');
});

Route::controller(OperationsController::class)->prefix('operations')->group(function () {
    Route::get('sources', 'sources')->name('admin.workspace.operations.sources');
    Route::post('sources', 'saveSource')->name('admin.workspace.operations.sources.save');
    Route::get('status', 'status')->name('admin.workspace.operations.status');
    Route::get('ingestion', 'ingestion')->name('admin.workspace.operations.ingestion');
    Route::post('ingestion', 'saveIngestion')->name('admin.workspace.operations.ingestion.save');
    Route::post('ingestion/website-forms', 'importWebsiteForms')->name('admin.workspace.operations.ingestion.website');
    Route::post('events/{id}/retry', 'retryEvent')->whereNumber('id')->name('admin.workspace.operations.events.retry');
    Route::post('leads/{id}/qualification', 'profile')->whereNumber('id')->name('admin.workspace.operations.profile');
});

Route::post('opportunities/{id}/financials', [OpportunityProfileController::class, 'save'])->whereNumber('id')->name('admin.workspace.opportunities.financials');

Route::get('assets/status', [AssetController::class, 'status'])->name('admin.workspace.assets.status');
Route::post('assets/sync', [AssetController::class, 'sync'])->name('admin.workspace.assets.sync');
Route::get('assets/{assetType}/{id}', [AssetController::class, 'show'])->whereNumber('id')->name('admin.workspace.assets.show');
Route::post('assets/{assetType}/{id}', [AssetController::class, 'save'])->whereNumber('id')->name('admin.workspace.assets.save');

Route::post('leads/bulk-edit', BulkLeadController::class)->name('admin.workspace.leads.bulk');

Route::controller(NativeAccountController::class)->prefix('native')->group(function () {
    Route::get('', 'index')->name('admin.workspace.native.index');
    Route::post('connect', 'connect')->name('admin.workspace.native.connect');
    Route::get('callback', 'callback')->name('admin.workspace.native.callback');
    Route::get('{id}', 'show')->whereNumber('id')->name('admin.workspace.native.show');
    Route::post('{id}/sync', 'sync')->whereNumber('id')->name('admin.workspace.native.sync');
    Route::match(['GET', 'POST'], '{id}/enrollment', 'enrollment')->whereNumber('id')->name('admin.workspace.native.enrollment');
    Route::post('{id}/action', 'action')->whereNumber('id')->name('admin.workspace.native.action');
    Route::post('{id}/webhook', 'webhook')->whereNumber('id')->name('admin.workspace.native.webhook');
    Route::post('{id}/disconnect', 'disconnect')->whereNumber('id')->name('admin.workspace.native.disconnect');
    Route::get('{id}/calls/{callId}', 'callDetail')->whereNumber('id')->name('admin.workspace.native.call');
});

Route::controller(CustomerController::class)->group(function () {
    Route::get('customers', 'index')->name('admin.workspace.customers.index');
    Route::post('customers', 'create')->name('admin.workspace.customers.create');
    Route::get('customers/{id}', 'show')->whereNumber('id')->name('admin.workspace.customers.show');
    Route::post('customers/{id}', 'save')->whereNumber('id')->name('admin.workspace.customers.save');
    Route::post('customers/{id}/payments', 'storePayment')->whereNumber('id')->name('admin.workspace.customers.payments.store');
    Route::delete('customers/{id}/payments/{payment}', 'deletePayment')->whereNumber(['id', 'payment'])->name('admin.workspace.customers.payments.delete');
    Route::get('customers/export', 'export')->name('admin.workspace.customers.export');
    Route::post('customers/import', 'importPreview')->name('admin.workspace.customers.import');
    Route::post('customers/import/apply', 'importApply')->name('admin.workspace.customers.import.apply');
    Route::get('operations/billing', 'billing')->name('admin.workspace.billing.index');
    Route::post('operations/billing', 'connectBilling')->name('admin.workspace.billing.connect');
    Route::post('operations/billing/{id}/sync', 'syncBilling')->whereNumber('id')->name('admin.workspace.billing.sync');
    Route::post('operations/billing/square', 'connectSquare')->middleware('throttle:10,1')->name('admin.workspace.billing.square');
    Route::delete('operations/billing/{id}', 'disconnectBilling')->whereNumber('id')->name('admin.workspace.billing.disconnect');
    Route::post('operations/billing-links/{id}', 'linkBilling')->whereNumber('id')->name('admin.workspace.billing.link');
    Route::get('revenue', 'revenue')->name('admin.workspace.revenue.index');
});

Route::controller(CalendarController::class)->prefix('calendar')->group(function () {
    Route::get('', 'index')->name('admin.workspace.calendar.index');
    Route::get('connect', 'connect')->name('admin.workspace.calendar.connect');
    Route::post('{id}/sync', 'sync')->whereNumber('id')->name('admin.workspace.calendar.sync');
    Route::post('{id}/selection', 'select')->whereNumber('id')->name('admin.workspace.calendar.select');
    Route::post('{id}/availability', 'availability')->whereNumber('id')->name('admin.workspace.calendar.availability');
    Route::post('{id}/events', 'create')->whereNumber('id')->name('admin.workspace.calendar.create');
    Route::post('{id}/update', 'update')->whereNumber('id')->name('admin.workspace.calendar.update');
    Route::post('{id}/cancel', 'cancel')->whereNumber('id')->name('admin.workspace.calendar.cancel');
});

Route::controller(CommunicationCenterController::class)->prefix('mail-center')->group(function () {
    Route::post('compose', 'compose')->name('admin.workspace.mail.compose');
    Route::put('jarvis-drafts/{id}', 'updateJarvisDraft')->whereNumber('id')->name('admin.workspace.mail.jarvis.update');
    Route::post('jarvis-drafts/{id}/dismiss', 'dismissJarvisDraft')->whereNumber('id')->name('admin.workspace.mail.jarvis.dismiss');
    Route::get('{id}/thread', 'thread')->whereNumber('id')->name('admin.workspace.mail.thread');
    Route::post('{id}/modify', 'modify')->whereNumber('id')->name('admin.workspace.mail.modify');
    Route::get('{id}/attachments/{remoteAttachment}', 'attachment')->whereNumber('id')->name('admin.workspace.mail.attachment');
    Route::post('{id}/signature', 'signature')->whereNumber('id')->name('admin.workspace.mail.signature');
    Route::post('{id}/analyze', 'analyze')->whereNumber('id')->name('admin.workspace.mail.analyze');
    Route::post('{id}/draft', 'draftReply')->whereNumber('id')->name('admin.workspace.mail.draft');
    Route::post('actions/{id}', 'action')->whereNumber('id')->name('admin.workspace.mail.action');
});

Route::post('mailboxes/{id}/history', [MailboxController::class, 'history'])->whereNumber('id')->name('admin.workspace.mailboxes.history');
Route::post('leads/{id}/documents', [LeadDocumentController::class, 'upload'])->whereNumber('id')->name('admin.workspace.documents.upload');
Route::get('leads/{id}/documents/{documentId}', [LeadDocumentController::class, 'download'])->whereNumber(['id', 'documentId'])->name('admin.workspace.documents.download');
Route::get('leads/{id}/activity-files/{legacyFileId}', [LeadDocumentController::class, 'legacy'])->whereNumber(['id', 'legacyFileId'])->name('admin.workspace.documents.legacy');

Route::get('parallel-dialer-template', [ParallelDialerController::class, 'csvTemplate'])->name('admin.workspace.parallel.csv.template');
Route::post('parallel-dialer-csv', [ParallelDialerController::class, 'csvPreview'])->name('admin.workspace.parallel.csv.upload');
Route::get('parallel-dialer-csv/{id}', [ParallelDialerController::class, 'csvShow'])->whereNumber('id')->name('admin.workspace.parallel.csv.preview');
Route::post('parallel-dialer-csv/{id}', [ParallelDialerController::class, 'csvCommit'])->whereNumber('id')->name('admin.workspace.parallel.csv.commit');
Route::get('parallel-dialer-csv/{id}/progress', [ParallelDialerController::class, 'csvProgress'])->whereNumber('id')->name('admin.workspace.parallel.csv.progress');

Route::post('parallel-dialer-ponds', [ParallelDialerController::class, 'savePond'])->name('admin.workspace.parallel.ponds.save');

Route::get('mailboxes/{id}/progress', [MailboxController::class, 'progress'])->whereNumber('id')->name('admin.workspace.mailboxes.progress');

// Self-serve workspace subscription, and the main CRM's list of workspaces.
Route::get('subscription', [BillingController::class, 'index'])->name('admin.workspace.subscription.index');
Route::post('subscription/checkout', [BillingController::class, 'checkout'])->name('admin.workspace.subscription.checkout');
Route::post('subscription/portal', [BillingController::class, 'portal'])->name('admin.workspace.subscription.portal');
Route::get('settings/workspaces', [BillingController::class, 'tenants'])->name('admin.workspace.tenants.index');
Route::put('settings/workspaces/stripe', [BillingController::class, 'stripeKey'])->name('admin.workspace.tenants.stripe');
Route::put('settings/workspaces/{id}', [BillingController::class, 'updateTenant'])->whereNumber('id')->name('admin.workspace.tenants.update');

// Real Estate workspace. Hidden (404) when REAL_ESTATE_ENABLED=false.
Route::controller(RealEstateController::class)->prefix('real-estate')->group(function () {
    Route::get('', 'index')->name('admin.workspace.real_estate.index');
    Route::get('search', 'search')->name('admin.workspace.real_estate.search');
    Route::get('rows', 'rowsPage')->name('admin.workspace.real_estate.rows');
    Route::post('area', 'area')->name('admin.workspace.real_estate.area');
    Route::post('lookup', 'lookup')->name('admin.workspace.real_estate.lookup');
    Route::post('listings/import', 'importListings')->middleware('throttle:10,1')->name('admin.workspace.real_estate.listings');
    Route::post('calculate', 'calculate')->name('admin.workspace.real_estate.calculate');
    Route::get('properties/{id}', 'show')->whereNumber('id')->name('admin.workspace.real_estate.show');
    Route::get('properties/{id}/rent-benchmark', 'rentBenchmark')->whereNumber('id')->name('admin.workspace.real_estate.rent_benchmark');
    Route::post('properties/{id}/refresh', 'refresh')->whereNumber('id')->name('admin.workspace.real_estate.refresh');
    Route::patch('properties/{id}', 'correct')->whereNumber('id')->name('admin.workspace.real_estate.correct');
    Route::post('properties/{id}/crm', 'saveToCrm')->whereNumber('id')->name('admin.workspace.real_estate.save');
    Route::post('properties/{id}/skip-trace', 'skipTrace')->whereNumber('id')->name('admin.workspace.real_estate.skip');
    Route::post('lists/quick', 'quickList')->name('admin.workspace.real_estate.lists.quick');
    Route::get('blacksync-campaigns', 'campaigns')->name('admin.workspace.real_estate.campaigns');
    Route::post('lists/{list}/campaign', 'listToCampaign')->whereNumber('list')->name('admin.workspace.real_estate.lists.campaign');
    Route::post('lists/{list}/skip-trace', 'skipTraceList')->whereNumber('list')->name('admin.workspace.real_estate.lists.skip');
    Route::post('properties/{id}/task', 'task')->whereNumber('id')->name('admin.workspace.real_estate.task');
    Route::post('properties/{id}/consent', 'consent')->whereNumber('id')->name('admin.workspace.real_estate.consent');
    Route::post('properties/{id}/summary', 'summary')->whereNumber('id')->name('admin.workspace.real_estate.summary');
    Route::post('properties/{id}/comps/{comp}', 'toggleComp')->whereNumber(['id', 'comp'])->name('admin.workspace.real_estate.comp');
    Route::get('properties/{id}/analysis', 'analyze')->whereNumber('id')->name('admin.workspace.real_estate.analyze');
    Route::post('properties/{id}/analysis', 'saveAnalysis')->whereNumber('id')->name('admin.workspace.real_estate.analysis.store');
    Route::put('properties/{id}/analysis/{analysis}', 'analysisStatus')->whereNumber(['id', 'analysis'])->name('admin.workspace.real_estate.analysis.status');
    Route::get('lists', 'lists')->name('admin.workspace.real_estate.lists.index');
    Route::post('lists', 'storeList')->name('admin.workspace.real_estate.lists.store');
    Route::post('lists/{list}/members', 'addToList')->whereNumber('list')->name('admin.workspace.real_estate.lists.add');
    Route::delete('lists/{list}/members', 'removeFromList')->whereNumber('list')->name('admin.workspace.real_estate.lists.remove');
    Route::delete('lists/{list}', 'deleteList')->whereNumber('list')->name('admin.workspace.real_estate.lists.delete');
    Route::get('lists/{list}/export', 'exportList')->whereNumber('list')->name('admin.workspace.real_estate.lists.export');
    Route::post('outreach/preview', 'outreachPreview')->name('admin.workspace.real_estate.outreach.preview');
    Route::post('outreach/drafts', 'outreachDraft')->name('admin.workspace.real_estate.outreach.draft');
    Route::get('data-sources', 'settings')->name('admin.workspace.real_estate.settings');
    Route::post('data-sources/{provider}', 'saveProvider')->name('admin.workspace.real_estate.providers.save');
    Route::delete('data-sources/{provider}', 'removeProvider')->name('admin.workspace.real_estate.providers.delete');
    Route::post('pipelines/{preset}', 'installPipeline')->name('admin.workspace.real_estate.pipelines.install');
    Route::post('sample', 'loadSample')->name('admin.workspace.real_estate.sample.load');
    Route::delete('sample', 'removeSample')->name('admin.workspace.real_estate.sample.remove');
});

// Wholesaling, inside real estate workspaces only (404 elsewhere).
// Land deals on the wholesaling side (free county roll and sold land).
Route::controller(LandController::class)->prefix('real-estate/wholesale/land')->group(function () {
    Route::get('', 'index')->name('admin.workspace.real_estate.land');
    Route::post('import', 'import')->middleware('throttle:6,1')->name('admin.workspace.real_estate.land.import');
    Route::post('tag-forfeited', 'tagForfeited')->name('admin.workspace.real_estate.land.tag_forfeited');
    Route::post('county', 'countyImport')->middleware('throttle:6,1')->name('admin.workspace.real_estate.land.county');
    Route::post('county/list', 'countyList')->middleware('throttle:6,1')->name('admin.workspace.real_estate.land.county_list');
    Route::post('upload', 'upload')->middleware('throttle:6,1')->name('admin.workspace.real_estate.land.upload');
    Route::get('properties/{id}/price', 'price')->whereNumber('id')->middleware('throttle:20,1')->name('admin.workspace.real_estate.land.price');
    Route::post('properties/{id}/pipeline', 'pipeline')->whereNumber('id')->name('admin.workspace.real_estate.land.pipeline');
    Route::get('properties/{id}/neighbors', 'neighbors')->whereNumber('id')->name('admin.workspace.real_estate.land.neighbors');
    Route::get('buyers', 'buyers')->name('admin.workspace.real_estate.land.buyers');
    Route::post('buyers', 'saveBuyers')->name('admin.workspace.real_estate.land.buyers.save');
    Route::get('lists/{list}/letters', 'letters')->whereNumber('list')->name('admin.workspace.real_estate.land.letters');
});

Route::controller(WholesaleController::class)->prefix('real-estate/wholesale')->group(function () {
    Route::get('', 'deals')->name('admin.workspace.real_estate.wholesale');
    Route::post('deals/{id}/terms', 'saveTerms')->whereNumber('id')->name('admin.workspace.real_estate.wholesale.terms');
    Route::post('deals/{id}/buyers/{buyer}', 'buyerStatus')->whereNumber(['id', 'buyer'])->name('admin.workspace.real_estate.wholesale.buyer_status');
    Route::post('deals/{id}/blast', 'blast')->whereNumber('id')->name('admin.workspace.real_estate.wholesale.blast');
    Route::get('buyers', 'buyers')->name('admin.workspace.real_estate.buyers');
    Route::post('buyers', 'storeBuyer')->name('admin.workspace.real_estate.buyers.store');
    Route::put('buyers/{buyer}', 'updateBuyer')->whereNumber('buyer')->name('admin.workspace.real_estate.buyers.update');
    Route::post('distress', 'mark')->name('admin.workspace.real_estate.distress');
    Route::post('switch', 'toggle')->name('admin.workspace.real_estate.wholesale.switch');
    Route::post('rotation', 'rotation')->name('admin.workspace.real_estate.wholesale.rotation');
    Route::get('buyers/find', 'findBuyers')->name('admin.workspace.real_estate.buyers.find');
    Route::post('buyers/find', 'scanBuyers')->name('admin.workspace.real_estate.buyers.scan');
    Route::post('buyers/found', 'saveFoundBuyers')->name('admin.workspace.real_estate.buyers.save_found');
    Route::post('buyers/import', 'importBuyers')->name('admin.workspace.real_estate.buyers.import');
    Route::get('scout', 'scout')->name('admin.workspace.real_estate.scout');
    Route::get('swarm', 'swarm')->name('admin.workspace.real_estate.swarm');
    Route::post('swarm/run', 'swarmRun')->middleware('throttle:20,1')->name('admin.workspace.real_estate.swarm.run');
    Route::post('swarm/comps', 'swarmComps')->middleware('throttle:30,1')->name('admin.workspace.real_estate.swarm.comps');
    Route::post('swarm/repairs', 'swarmRepairs')->middleware('throttle:12,1')->name('admin.workspace.real_estate.swarm.repairs');
    Route::post('swarm/save', 'swarmSave')->name('admin.workspace.real_estate.swarm.save');
    Route::post('scout', 'storeScout')->name('admin.workspace.real_estate.scout.store');
});

// BlackSync owner console (main CRM admins only): every workspace, create one, open it to set it up.
Route::get('owner', [OwnerController::class, 'index'])->name('admin.workspace.owner');
Route::post('owner/workspaces', [OwnerController::class, 'store'])->name('admin.workspace.owner.store');
Route::get('owner/workspaces/{id}', [OwnerController::class, 'show'])->whereNumber('id')->name('admin.workspace.owner.show');
Route::post('owner/workspaces/{id}/open', [OwnerController::class, 'enter'])->whereNumber('id')->name('admin.workspace.owner.enter');
Route::post('owner/workspaces/{id}/invite', [OwnerController::class, 'invite'])->whereNumber('id')->name('admin.workspace.owner.invite');
Route::post('owner/leave', [OwnerController::class, 'leave'])->name('admin.workspace.owner.leave');

// Workspace colour palette: set by an admin for everyone.
Route::post('appearance', [Appearance::class, 'update'])->name('admin.workspace.appearance');

// Settings → API: keys, base URLs and docs.
Route::controller(NangoController::class)->prefix('settings/integrations-hub/nango')->middleware('throttle:40,1')->group(function () {
    Route::get('', 'index')->name('admin.workspace.hub.nango');
    Route::post('{provider}/connect', 'connect')->name('admin.workspace.hub.nango.connect');
    Route::post('{provider}/enable', 'enable')->name('admin.workspace.hub.nango.enable');
});
Route::get('settings/integrations-hub', [IntegrationHubController::class, 'index'])->name('admin.workspace.hub.index');

// Settings → Google Drive: Sheets, CSV, Excel files, Doc tables and folders that keep leads and contacts in step.
Route::controller(GoogleDriveController::class)->prefix('settings/google-drive')->group(function () {
    Route::get('/', 'index')->name('admin.workspace.drive.index');
    Route::get('browse', 'browse')->middleware('throttle:120,1')->name('admin.workspace.drive.browse');
    Route::get('preview', 'preview')->middleware('throttle:60,1')->name('admin.workspace.drive.preview');
    Route::get('status', 'status')->name('admin.workspace.drive.status');
    Route::post('sources', 'store')->middleware('throttle:30,1')->name('admin.workspace.drive.store');
    Route::put('sources/{id}', 'update')->whereNumber('id')->name('admin.workspace.drive.update');
    Route::post('sources/{id}/sync', 'run')->whereNumber('id')->middleware('throttle:30,1')->name('admin.workspace.drive.sync');
    Route::delete('sources/{id}', 'destroy')->whereNumber('id')->name('admin.workspace.drive.delete');
    Route::delete('accounts/{id}', 'disconnect')->whereNumber('id')->name('admin.workspace.drive.disconnect');
});
Route::get('settings/api', [ApiKeysController::class, 'index'])->name('admin.workspace.api.index');
Route::post('settings/api', [ApiKeysController::class, 'store'])->name('admin.workspace.api.store');
Route::delete('settings/api/{keyKind}/{id}', [ApiKeysController::class, 'destroy'])->whereIn('keyKind', ['rest', 'blacksync'])->whereNumber('id')->name('admin.workspace.api.delete');

// "About this lead": fill empty fields from the lead's calls and website.
Route::post('leads/{id}/autofill', [LeadController::class, 'autofill'])->whereNumber('id')->name('admin.workspace.leads.autofill');
