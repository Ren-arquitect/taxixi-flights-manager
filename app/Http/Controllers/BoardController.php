<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\Flight;

class BoardController extends Controller
{
    /**
     * Determina la TZ "de origen" según el aeropuerto (igual que el scraper).
     */
    private function tzForAirport(string $iata): string
    {
        $canary = ['FUE','LPA','TFN','TFS','ACE','SPC','GMZ','VDE'];
        return in_array(strtoupper($iata), $canary, true) ? 'Atlantic/Canary' : 'Europe/Madrid';
    }

    /**
     * Muestra el panel.
     * Solo vuelos cuya mejor hora (REAL > ESTIMADA > PROGRAMADA)
     * sea desde hace 30 minutos en adelante, ordenados cronológicamente.
     */
    public function index(Request $request)
    {
        $type       = $request->input('type', 'arrivals'); // arrivals|departures
        $airport    = strtoupper($request->input('airport', 'FUE'));
        $aheadHours = (int) $request->input('ahead', 24);  // ventana futura (por defecto 24h)

        // TZ de origen (debe coincidir con la usada al guardar por el scraper)
        $originTz = $this->tzForAirport($airport);

        // Ventana: desde ahora-30min hasta ahora+ahead (todo en TZ de origen)
        $nowLocal = Carbon::now($originTz);
        $from     = $nowLocal->copy()->subMinutes(30);
        $to       = $nowLocal->copy()->addHours(max(1, $aheadHours));

        // Mejor hora para ordenar/filtrar
        $bestExpr = "COALESCE(actual_at, estimated_at, scheduled_at)";

        // Consulta
        $flights = Flight::query()
            ->where('airport', $airport)
            ->where('type', $type)
            ->whereRaw("$bestExpr >= ? AND $bestExpr <= ?", [
                $from->toDateTimeString(),
                $to->toDateTimeString(),
            ])
            ->orderByRaw("$bestExpr ASC")
            ->get();

        // Último scraped_at del conjunto
        $lastScrape = Flight::query()
            ->where('airport', $airport)
            ->where('type', $type)
            ->max('scraped_at');

        // Pasamos sourceTz para que el Blade NO caiga al env('FLIGHTS_SOURCE_TZ')
        return view('board', [
            'flights'    => $flights,
            'type'       => $type,
            'airport'    => $airport,
            'lastScrape' => $lastScrape,
            'sourceTz'   => $originTz,    // 👈 clave para evitar el -1h
        ]);
    }
}
