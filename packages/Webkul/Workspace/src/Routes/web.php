<?php

use Illuminate\Support\Facades\Route;
use Webkul\Workspace\Http\Controllers\ActivityController;
use Webkul\Workspace\Http\Controllers\ContactController;
use Webkul\Workspace\Http\Controllers\ConversationController;
use Webkul\Workspace\Http\Controllers\InboxController;
use Webkul\Workspace\Http\Controllers\LeadController;
use Webkul\Workspace\Http\Controllers\OpportunityController;
use Webkul\Workspace\Http\Controllers\ReportController;
use Webkul\Workspace\Http\Controllers\SearchController;
use Webkul\Workspace\Http\Controllers\SmartViewController;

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

Route::get('contacts', [ContactController::class, 'index'])->name('admin.workspace.contacts.index');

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
