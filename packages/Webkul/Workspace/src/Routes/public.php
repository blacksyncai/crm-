<?php

use Illuminate\Support\Facades\Route;
use Webkul\Workspace\Http\Controllers\ClerkController;
use Webkul\Workspace\Http\Controllers\InvitationController;
use Webkul\Workspace\Http\Controllers\OnboardingController;

Route::controller(InvitationController::class)->prefix('join')->group(function () {
    Route::get('{token}', 'show')->name('admin.workspace.join.show');

    Route::post('{token}', 'accept')->middleware('throttle:10,1')->name('admin.workspace.join.accept');
});

Route::get('clerk', [ClerkController::class, 'login'])->name('admin.workspace.clerk.login');
Route::post('clerk/session', [ClerkController::class, 'exchange'])->middleware('throttle:10,1')->name('admin.workspace.clerk.exchange');
Route::post('clerk/logout', [ClerkController::class, 'logout'])->name('admin.workspace.clerk.logout');
Route::get('clerk/account', [ClerkController::class, 'account'])->name('admin.workspace.clerk.account');

Route::get('onboarding', [OnboardingController::class, 'show'])->name('admin.workspace.onboarding.show');
Route::post('onboarding', [OnboardingController::class, 'save'])->middleware('throttle:10,1')->name('admin.workspace.onboarding.save');
Route::get('onboarding/setup', [OnboardingController::class, 'setup'])->name('admin.workspace.onboarding.setup');
Route::get('onboarding/setup/status', [OnboardingController::class, 'status'])->middleware('throttle:120,1')->name('admin.workspace.onboarding.status');
Route::get('onboarding/enter', [OnboardingController::class, 'enter'])->middleware('throttle:20,1')->name('admin.workspace.onboarding.enter');
