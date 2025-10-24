<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

class AenaFetcherScraper implements AenaFetcher
{
    /**
     * @param  string      $airport  IATA (ej. FUE)
     * @param  string|null $type     'arrivals' | 'departures' | null
     * @return array{items: array<int, array>, fetched_at: \Illuminate\Support\Carbon}
     */
    public function fetch(string $airport, ?string $type = null): array
    {
        // Permite config y fallback a env o 'fixture'
        $mode = config('aena.fetcher_mode', env('AENA_FETCH_MODE', 'fixture'));

        // =========================
        // MODO FIXTURE (JSON local)
        // =========================
        if ($mode === 'fixture') {
            $path = config('aena.fixture_path', storage_path('app/fixtures/fue_arrivals.sample.json'));

            if (!File::exists($path)) {
                return ['items' => [], 'fetched_at' => Carbon::now('UTC')];
            }

            $json = json_decode(File::get($path), true) ?: [];
            // Si el fixture viene como objeto con "items", soportarlo
            $items = is_array($json) ? $json : Arr::get($json, 'items', []);
            // Filtro opcional por type para no mezclar
            if ($type) {
                $items = array_values(array_filter($items, fn ($i) => ($i['type'] ?? null) === $type));
            }

            return [
                'items'      => $items,
                'fetched_at' => Carbon::now('UTC'),
            ];
        }

        // =========================
        // MODO SCRAPER REAL
        // =========================
        $scraper = $this->resolveScraper(); // intenta App\Scraping\AenaScraper y App\Services\AenaScraper
        if ($scraper) {
            try {
                // Tu clase expone fetch($airport, $type) o fetchFlights; soportamos ambos.
                $items = method_exists($scraper, 'fetch')
                    ? $scraper->fetch($airport, $type)
                    : (method_exists($scraper, 'fetchFlights') ? $scraper->fetchFlights($airport, $type ?? 'arrivals') : []);

                return [
                    'items'      => is_array($items) ? $items : [],
                    'fetched_at' => Carbon::now('UTC'),
                ];
            } catch (\Throwable $e) {
                report($e);
                return ['items' => [], 'fetched_at' => Carbon::now('UTC')];
            }
        }

        // Si no hay scraper disponible, devolvemos vacío (evita errores del comando)
        return ['items' => [], 'fetched_at' => Carbon::now('UTC')];
    }

    /**
     * Intenta resolver el scraper en dos ubicaciones para compatibilidad:
     * - \App\Scraping\AenaScraper
     * - \App\Services\AenaScraper   (tu clase actual)
     */
    private function resolveScraper(): ?object
    {
        foreach ([
            '\\App\\Scraping\\AenaScraper',
            '\\App\\Services\\AenaScraper',
        ] as $fqcn) {
            if (class_exists($fqcn)) {
                return app($fqcn);
            }
        }
        return null;
    }
}
