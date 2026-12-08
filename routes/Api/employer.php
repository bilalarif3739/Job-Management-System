<?php

use App\Http\Controllers\EmployerCompanyController;
use App\Http\Controllers\EmployerApplicationController;
use App\Http\Controllers\EmployerJobController;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.token', EnsureUserHasRole::class.':employer'])
    ->prefix('employer')
    ->group(function (): void {
        Route::get('/company', [EmployerCompanyController::class, 'show']);
        Route::put('/company', [EmployerCompanyController::class, 'update']);
        Route::post('/company/logo', [EmployerCompanyController::class, 'updateLogo']);
        Route::delete('/company/logo', [EmployerCompanyController::class, 'deleteLogo']);

        Route::get('/jobs', [EmployerJobController::class, 'index']);
        Route::post('/jobs', [EmployerJobController::class, 'store']);
        Route::get('/jobs/{jobId}', [EmployerJobController::class, 'show'])->whereNumber('jobId');
        Route::put('/jobs/{jobId}', [EmployerJobController::class, 'update'])->whereNumber('jobId');
        Route::delete('/jobs/{jobId}', [EmployerJobController::class, 'destroy'])->whereNumber('jobId');
        Route::post('/jobs/{jobId}/submit', [EmployerJobController::class, 'submit'])->whereNumber('jobId');
        Route::post('/jobs/{jobId}/close', [EmployerJobController::class, 'close'])->whereNumber('jobId');
        Route::get('/jobs/{jobId}/applications', [EmployerApplicationController::class, 'index'])->whereNumber('jobId');
        Route::get('/applications/{applicationId}', [EmployerApplicationController::class, 'show'])->whereNumber('applicationId');
        Route::patch('/applications/{applicationId}/status', [EmployerApplicationController::class, 'updateStatus'])->whereNumber('applicationId');
        Route::get('/applications/{applicationId}/resume/download', [EmployerApplicationController::class, 'downloadResume'])->whereNumber('applicationId');
    });
