<?php

use Illuminate\Support\Facades\Route;
use Webkul\Workspace\Http\Controllers\ActivityController;
use Webkul\Workspace\Http\Controllers\AiController;
use Webkul\Workspace\Http\Controllers\ClerkController;
use Webkul\Workspace\Http\Controllers\ContactController;
use Webkul\Workspace\Http\Controllers\ConversationController;
use Webkul\Workspace\Http\Controllers\EmailController;
use Webkul\Workspace\Http\Controllers\InboxController;
use Webkul\Workspace\Http\Controllers\IndustryController;
use Webkul\Workspace\Http\Controllers\LeadController;
use Webkul\Workspace\Http\Controllers\MailboxController;
use Webkul\Workspace\Http\Controllers\McpController;
use Webkul\Workspace\Http\Controllers\NotificationController;
use Webkul\Workspace\Http\Controllers\OpportunityAgentController;
use Webkul\Workspace\Http\Controllers\OpportunityController;
use Webkul\Workspace\Http\Controllers\PhoneController;
use Webkul\Workspace\Http\Controllers\PlatformController;
use Webkul\Workspace\Http\Controllers\ReportController;
use Webkul\Workspace\Http\Controllers\SearchController;
use Webkul\Workspace\Http\Controllers\Settings\IntegrationController;
use Webkul\Workspace\Http\Controllers\Settings\NotificationSettingsController;
use Webkul\Workspace\Http\Controllers\Settings\PhoneNumberController;
use Webkul\Workspace\Http\Controllers\Settings\SettingsController;
use Webkul\Workspace\Http\Controllers\Settings\TeamController;
use Webkul\Workspace\Http\Controllers\SmartViewController;
use Webkul\Workspace\Http\Controllers\TaskController;
use Webkul\Workspace\Http\Controllers\TelephonyController;

Route::get('', [InboxController::class, 'index'])->name('admin.workspace.inbox.index');

Route::get('search', SearchController::class)->name('admin.workspace.search');

Route::controller(OpportunityController::class)->prefix('opportunities')->group(function () {
    Route::get('', 'index')->name('admin.workspace.opportunities.index');

    Route::get('list', 'list')->name('admin.workspace.opportunities.list');

    Route::put('{id}/stage', 'updateStage')->name('admin.workspace.opportunities.stage');
});

Route::controller(LeadController::class)->prefix('leads')->group(function () {
    Route::get('', 'index')->name('admin.workspace.leads.index');

    Route::post('', 'store')->name('admin.workspace.leads.store');

    Route::post('mass-status', 'massStatus')->name('admin.workspace.leads.mass_status');

    Route::get('{id}', 'view')->name('admin.workspace.leads.view');

    Route::put('{id}/status', 'updateStatus')->name('admin.workspace.leads.status');
});

Route::post('leads/{id}/emails', [EmailController::class, 'send'])->name('admin.workspace.leads.email');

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
});

Route::get('reports', [ReportController::class, 'index'])->name('admin.workspace.reports.index');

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
    Route::post('preferences', 'preferences')->name('admin.workspace.phone.preferences');
    Route::post('token', 'token')->middleware('throttle:20,1')->name('admin.workspace.phone.token');
    Route::post('dial', 'dial')->middleware('throttle:30,1')->name('admin.workspace.phone.dial');
});
Route::post('leads/{id}/communicate', [TelephonyController::class, 'send'])->whereNumber('id')->name('admin.workspace.communications.send');
Route::post('calls/{id}/transcript', [TelephonyController::class, 'transcript'])->whereNumber('id')->name('admin.workspace.communications.transcript');
Route::get('settings/phone-numbers', [PhoneNumberController::class, 'index'])->name('admin.workspace.phone_numbers.index');
Route::post('settings/phone-numbers/select', [PhoneNumberController::class, 'select'])->name('admin.workspace.phone_numbers.select');
Route::post('settings/phone-numbers/buy', [PhoneNumberController::class, 'buy'])->middleware('throttle:10,1')->name('admin.workspace.phone_numbers.buy');
Route::get('settings/connections', [MailboxController::class, 'index'])->name('admin.workspace.mailboxes.index');
Route::put('settings/providers/{provider}', [MailboxController::class, 'settings'])->name('admin.workspace.providers.update');
Route::get('mailboxes/{provider}/connect', [MailboxController::class, 'connect'])->name('admin.workspace.mailboxes.connect');
Route::get('mailboxes/{provider}/callback', [MailboxController::class, 'callback'])->name('admin.workspace.mailboxes.callback');
Route::post('mailboxes/{id}/sync', [MailboxController::class, 'sync'])->whereNumber('id')->name('admin.workspace.mailboxes.sync');
Route::delete('mailboxes/{id}', [MailboxController::class, 'destroy'])->whereNumber('id')->name('admin.workspace.mailboxes.delete');
Route::get('settings/ai-connections', [McpController::class, 'index'])->name('admin.workspace.mcp.index');
Route::post('settings/ai-connections', [McpController::class, 'createKey'])->name('admin.workspace.mcp.create');
Route::delete('settings/ai-connections/{id}', [McpController::class, 'revoke'])->whereNumber('id')->name('admin.workspace.mcp.revoke');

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
