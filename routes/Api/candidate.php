<?php

use App\Http\Controllers\CandidateProfileController;
use App\Http\Controllers\CandidateResumeController;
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
    });
