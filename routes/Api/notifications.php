<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth.token')
    ->prefix('notifications')
    ->group(function (): void {
        Route::get('/', [NotificationController::class, 'index']);
        Route::patch('/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::patch('/{notificationId}/read', [NotificationController::class, 'markAsRead']);
    });
