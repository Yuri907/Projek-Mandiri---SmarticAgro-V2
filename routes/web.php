<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\RawDataPageController;
use App\Http\Middleware\EnsureLoggedIn;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — SMARTIC AGRO
|--------------------------------------------------------------------------
| Read-only two-page (wajib login) monitoring web application:
| - "/" -> Monitoring Geospasial (Interactive Leaflet map hero + latest sensor cards)
| - "/raw-data" -> Raw Data (Full history, search, server-side pagination, export)
*/

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'store'])->name('login.store');

Route::middleware(EnsureLoggedIn::class)->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/raw-data', RawDataPageController::class)->name('raw-data');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
