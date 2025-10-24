<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\FlightsController;

/*
|----------------------------------------------------------------------
| API v1 (nuevos endpoints)
|----------------------------------------------------------------------
| /api/v1/flights/live   → hoy, no archivados
| /api/v1/flights/day    → día completo (incluye archivados)
*/
Route::prefix('v1')->group(function () {
    Route::get('flights/live', [FlightsController::class, 'live'])->name('api.v1.flights.live');
    Route::get('flights/day',  [FlightsController::class, 'day'])->name('api.v1.flights.day');
});

/*
|----------------------------------------------------------------------
| Legacy / compat (lo que ya usaba tu pantalla)
|----------------------------------------------------------------------
| /api/{type}/{airport}  → live
| /api/arrivals/{airport?}
| /api/departures/{airport?}
*/
Route::get('{type}/{airport}', [FlightsController::class, 'legacy'])
    ->where(['type' => 'arrivals|departures'])
    ->name('api.flights.legacy');

Route::get('arrivals/{airport?}',   [FlightsController::class, 'legacy'])
    ->defaults('type','arrivals')
    ->name('api.arrivals');

Route::get('departures/{airport?}', [FlightsController::class, 'legacy'])
    ->defaults('type','departures')
    ->name('api.departures');
