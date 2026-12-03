<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\Admin\EnsureAdministrator;
use Illuminate\Support\Facades\Route;

Route::prefix('api/admin')->name('api.admin.')
    ->middleware(['auth', EnsureAdministrator::class, 'throttle:60,1,api.admin:'])
    ->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::patch('/users/{user}', [UserController::class, 'update'])->whereNumber('user')->name('users.update');
        Route::patch('/users/{user}/status', [UserController::class, 'status'])->whereNumber('user')->name('users.status');
    });
