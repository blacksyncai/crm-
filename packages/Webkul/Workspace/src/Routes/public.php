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
