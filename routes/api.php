<?php

use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\MapPointController;
use App\Http\Controllers\Api\MeasurementController;
use App\Http\Controllers\Api\OverviewController;
use App\Http\Middleware\EnsureLoggedIn;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — SMARTIC AGRO (v1)
|--------------------------------------------------------------------------
| All endpoints are strictly read-only GET routes.
| No mutation (POST/PUT/PATCH/DELETE) allowed on sensor readings.
*/

// overview sengaja tanpa login: dipakai aplikasi Flutter (/app) yang tidak punya sesi web.
Route::get('v1/monitoring/overview', OverviewController::class)
    ->middleware('throttle:120,1')
    ->name('api.v1.monitoring.overview');

Route::prefix('v1/monitoring')->middleware(['web', EnsureLoggedIn::class, 'throttle:120,1'])->group(function () {
    Route::get('/points',MapPointController::class)->name('api.v1.monitoring.points');
    Route::get('/measurements', [MeasurementController::class, 'index'])->name('api.v1.monitoring.measurements.index');
    Route::get('/measurements/{record_key}', [MeasurementController::class, 'show'])->name('api.v1.monitoring.measurements.show');

    Route::get('/exports', ExportController::class)
        ->middleware(['throttle:30,1'])
        ->name('api.v1.monitoring.exports');
});
