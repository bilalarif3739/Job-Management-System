<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminModerationController;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.token', EnsureUserHasRole::class.':admin'])
    ->prefix('admin')
    ->group(function (): void {
        Route::get('/overview', [AdminController::class, 'overview']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::patch('/users/{userId}/status', [AdminController::class, 'updateStatus'])->whereNumber('userId');

        Route::get('/companies', [AdminModerationController::class, 'companies']);
        Route::patch('/companies/{companyId}/status', [AdminModerationController::class, 'updateCompanyStatus'])->whereNumber('companyId');
        Route::get('/jobs', [AdminModerationController::class, 'jobs']);
        Route::patch('/jobs/{jobId}/status', [AdminModerationController::class, 'updateJobStatus'])->whereNumber('jobId');
        Route::get('/job-reports', [AdminModerationController::class, 'reports']);
        Route::patch('/job-reports/{reportId}/status', [AdminModerationController::class, 'updateReportStatus'])->whereNumber('reportId');
    });
