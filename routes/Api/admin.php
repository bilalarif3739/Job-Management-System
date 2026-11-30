<?php

use App\Http\Controllers\AdminController;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.token', EnsureUserHasRole::class.':admin'])
    ->prefix('admin')
    ->group(function (): void {
        Route::get('/overview', [AdminController::class, 'overview']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::patch('/users/{userId}/status', [AdminController::class, 'updateStatus'])->whereNumber('userId');
    });
