<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\KioskController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::get('/kiosk/{branch}/qr', [KioskController::class, 'qr'])->middleware('throttle:60,1');
Route::get('/avatars/{file}', [AdminController::class, 'avatar'])->where('file', '[A-Za-z0-9._-]+');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AttendanceController::class, 'me']);
    Route::post('/attendance/scan', [AttendanceController::class, 'scan'])->middleware('throttle:10,1');

    Route::prefix('admin')->group(function () {
        Route::middleware(EnsureRole::class . ':admin,hr')->group(function () {
            Route::get('/users', [AdminController::class, 'users']);
            Route::post('/users', [AdminController::class, 'storeUser']);
            Route::put('/users/{user}', [AdminController::class, 'updateUser']);
            Route::get('/branches', [AdminController::class, 'branches']);
            Route::put('/attendances/{attendance}', [AdminController::class, 'correct']);
        });

        Route::middleware(EnsureRole::class . ':admin')->group(function () {
            Route::post('/branches', [AdminController::class, 'storeBranch']);
            Route::put('/branches/{branch}', [AdminController::class, 'updateBranch']);
            Route::post('/branches/{branch}/reset-kiosk', [AdminController::class, 'resetKiosk']);
        });
    });
});
