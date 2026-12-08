<?php

use App\Http\Controllers\CategoryController;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Support\Facades\Route;

Route::get('/categories', [CategoryController::class, 'index']);

Route::middleware(['auth.token', EnsureUserHasRole::class.':admin'])
    ->prefix('admin/categories')
    ->group(function (): void {
        Route::get('/', [CategoryController::class, 'adminIndex']);
        Route::post('/', [CategoryController::class, 'store']);
        Route::patch('/{categoryId}', [CategoryController::class, 'update'])->whereNumber('categoryId');
    });
