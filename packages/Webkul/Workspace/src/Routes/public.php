<?php

use Illuminate\Support\Facades\Route;
use Webkul\Workspace\Http\Controllers\InvitationController;

Route::controller(InvitationController::class)->prefix('join')->group(function () {
    Route::get('{token}', 'show')->name('admin.workspace.join.show');

    Route::post('{token}', 'accept')->middleware('throttle:10,1')->name('admin.workspace.join.accept');
});
