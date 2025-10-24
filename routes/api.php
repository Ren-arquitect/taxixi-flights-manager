<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\FlightsController;
use App\Http\Middleware\ApiKeyMiddleware;
use App\Http\Controllers\DocsController;

/*
|--------------------------------------------------------------------------
| API v1 (documentación pública)
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {
    Route::get('/openapi.json', [DocsController::class, 'openapiJson'])->name('docs.openapi');
   
});

/*
|--------------------------------------------------------------------------
| API v1 (endpoints principales)
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->middleware(ApiKeyMiddleware::class)->group(function () {
    Route::get('flights/live', [FlightsController::class, 'live'])->name('api.v1.flights.live');
    Route::get('flights/day',  [FlightsController::class, 'day'])->name('api.v1.flights.day');
    Route::get('ping', fn() => response()->json(['ok'=>true,'at'=>now()->toIso8601String()]))->name('api.v1.ping');
});

/*
|--------------------------------------------------------------------------
| Legacy / compatibilidad
|--------------------------------------------------------------------------
*/
Route::get('arrivals/{airport?}',   [FlightsController::class, 'legacy'])->defaults('type','arrivals')->name('api.arrivals');
Route::get('departures/{airport?}', [FlightsController::class, 'legacy'])->defaults('type','departures')->name('api.departures');
Route::get('{type}/{airport}', [FlightsController::class, 'legacy'])
    ->where(['type' => 'arrivals|departures'])
    ->name('api.flights.legacy');
