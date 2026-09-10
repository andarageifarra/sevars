<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'app' => config('app.name'),
            'time' => now()->toIso8601String(),
        ]);
    });

    // Public authentication.
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:60,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:60,1');

    // Authenticated session. Show/update on users is policy-gated
    // (admins any account, users their own) inside the controller.
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::match(['put', 'patch'], '/users/{user}', [UserController::class, 'update']);
    });

    // Admin-only user registry, creation, deletion, and approval queue.
    Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);
        Route::patch('/users/{user}/approve', [UserController::class, 'approve']);
        Route::patch('/users/{user}/reject', [UserController::class, 'reject']);
        Route::patch('/users/{user}/suspend', [UserController::class, 'suspend']);
        Route::patch('/users/{user}/reactivate', [UserController::class, 'reactivate']);
    });
});
