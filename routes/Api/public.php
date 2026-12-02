<?php

use App\Http\Controllers\PublicJobController;
use Illuminate\Support\Facades\Route;

Route::get('/jobs', [PublicJobController::class, 'index']);
Route::get('/jobs/{jobId}', [PublicJobController::class, 'show'])->whereNumber('jobId');
