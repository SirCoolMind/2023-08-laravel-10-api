<?php

use HafizRuslan\Vehicles\Http\Controllers\VehicleController;
use HafizRuslan\Vehicles\Http\Controllers\VehiclePartChangeController;
use HafizRuslan\Vehicles\Http\Controllers\VehiclePartController;
use Illuminate\Support\Facades\Route;

Route::group([
    'prefix'     => 'api/vehicles/v1/admin',
    'middleware' => ['api', 'auth:api'],
    'as'         => 'vehicles.v1.admin.',
], function () {
    Route::get('vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
    Route::post('vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
    Route::get('vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
    Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
    Route::delete('vehicles/{vehicle}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');
    Route::patch('vehicles/{vehicle}/mileage', [VehicleController::class, 'mileage'])->name('vehicles.mileage');
    Route::get('vehicles/{vehicle}/suggestions', [VehicleController::class, 'suggestions'])->name('vehicles.suggestions');

    Route::post('vehicles/{vehicle}/parts', [VehiclePartController::class, 'store'])->name('parts.store');
    Route::put('parts/{part}', [VehiclePartController::class, 'update'])->name('parts.update');
    Route::delete('parts/{part}', [VehiclePartController::class, 'destroy'])->name('parts.destroy');

    Route::get('parts/{part}/changes', [VehiclePartChangeController::class, 'index'])->name('changes.index');
    Route::post('parts/{part}/changes', [VehiclePartChangeController::class, 'store'])->name('changes.store');
    Route::put('changes/{change}', [VehiclePartChangeController::class, 'update'])->name('changes.update');
    Route::delete('changes/{change}', [VehiclePartChangeController::class, 'destroy'])->name('changes.destroy');
});
