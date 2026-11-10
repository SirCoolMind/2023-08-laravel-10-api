<?php

use App\Http\Controllers\Api\V1\CompleteTaskController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthzController;
use App\Http\Controllers\UserSettingAccountController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Core routes. Each package (finance, kpop-collection, work-project,
| uploaded-files) registers its own routes from its service provider.
|
*/

// Public
Route::get('/healthz', HealthzController::class);

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1'); // max 5 attempts per minute per IP

// Protected
Route::middleware('auth:api')->group(function () {
    Route::get('/user', fn (Request $request) => $request->user());
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::prefix('user-setting')->group(function () {
        Route::apiResource('account', UserSettingAccountController::class)->only(['index', 'update']);
    });

    Route::prefix('v1')->group(function () {
        Route::apiResource('/tasks', TaskController::class);
        Route::patch('/tasks/{task}/complete', CompleteTaskController::class);
    });
});
