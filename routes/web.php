<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\RawDataPageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — SMARTIC AGRO
|--------------------------------------------------------------------------
| Public read-only two-page monitoring web application:
| - "/" -> Monitoring Geospasial (Interactive Leaflet map hero + latest sensor cards)
| - "/raw-data" -> Raw Data (Full history, search, server-side pagination, export)
*/

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('/raw-data', RawDataPageController::class)->name('raw-data');
