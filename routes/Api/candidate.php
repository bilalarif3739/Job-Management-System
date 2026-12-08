<?php

use App\Http\Controllers\CandidateApplicationController;
use App\Http\Controllers\CandidateJobReportController;
use App\Http\Controllers\CandidateProfileController;
use App\Http\Controllers\CandidateResumeController;
use App\Http\Controllers\CandidateSavedJobController;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.token', EnsureUserHasRole::class.':candidate'])
    ->prefix('candidate')
    ->group(function (): void {
        Route::get('/profile', [CandidateProfileController::class, 'show']);
        Route::put('/profile', [CandidateProfileController::class, 'update']);

        Route::get('/resumes', [CandidateResumeController::class, 'index']);
        Route::post('/resumes', [CandidateResumeController::class, 'store']);
        Route::put('/resumes/{resumeId}', [CandidateResumeController::class, 'replace'])->whereNumber('resumeId');
        Route::get('/resumes/{resumeId}/download', [CandidateResumeController::class, 'download'])->whereNumber('resumeId');
        Route::patch('/resumes/{resumeId}/primary', [CandidateResumeController::class, 'makePrimary'])->whereNumber('resumeId');
        Route::delete('/resumes/{resumeId}', [CandidateResumeController::class, 'destroy'])->whereNumber('resumeId');

        Route::get('/saved-jobs', [CandidateSavedJobController::class, 'index']);
        Route::post('/saved-jobs', [CandidateSavedJobController::class, 'store']);
        Route::delete('/saved-jobs/{jobId}', [CandidateSavedJobController::class, 'destroy'])->whereNumber('jobId');

        Route::get('/applications', [CandidateApplicationController::class, 'index']);
        Route::post('/applications', [CandidateApplicationController::class, 'store']);
        Route::get('/applications/{applicationId}', [CandidateApplicationController::class, 'show'])->whereNumber('applicationId');

        Route::get('/job-reports', [CandidateJobReportController::class, 'index']);
        Route::post('/job-reports', [CandidateJobReportController::class, 'store']);
    });
