<?php

use App\Http\Controllers\Api\Backend\AuthController;
use App\Http\Controllers\Api\Backend\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::post('auth/login', [AuthController::class, 'postLogin'])->name('auth.login');
    Route::post('auth/logout', [AuthController::class, 'postLogout'])->name('auth.logout');
    Route::post('auth/refresh-token', [AuthController::class, 'postRefreshToken'])->name('auth.refresh');

    Route::middleware(['auth.user'])->group(function () {
        Route::get('me', [UserController::class, 'index']);
    });
});
