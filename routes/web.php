<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\DocsController;


/**
 * Rutas WEB (HTML)
 * - Solo vistas y redirecciones del panel
 * - NADA de /api aquí (la API vive en routes/api.php)
 */

// Vista del panel
Route::get('/board', [BoardController::class, 'index'])->name('board');

// Atajos cómodos a la vista del panel
Route::get('/board/arrivals/{airport?}', function ($airport = 'FUE') {
    return redirect()->route('board', ['airport' => $airport, 'type' => 'arrivals', 'hours' => 12]);
})->name('board.arrivals');

Route::get('/board/departures/{airport?}', function ($airport = 'FUE') {
    return redirect()->route('board', ['airport' => $airport, 'type' => 'departures', 'hours' => 12]);
})->name('board.departures');

// Home → panel
Route::get('/', fn () =>
    redirect()->route('board', ['airport' => 'FUE', 'type' => 'arrivals', 'hours' => 12])
);
// Docs UI (web)
// Documentación pública (sin API key)
Route::get('/docs/openapi.json', [DocsController::class, 'openapiJson'])->name('docs.openapi.web');
Route::get('/docs',               [DocsController::class, 'ui'])->name('docs.ui.web');

// (opcional) test rápido para verificar que web.php se carga
Route::get('/docs-test', fn() => response('<h1>WEB OK</h1>', 200)->header('Content-Type','text/html'));
Route::get('/docs/scalar',        [DocsController::class, 'scalar'])->name('docs.scalar.web'); // Scalar opcional