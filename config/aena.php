<?php

return [
    // fixture | scraper
    'fetcher_mode' => env('AENA_FETCH_MODE', 'fixture'),

    // ruta del JSON de pruebas
    'fixture_path' => storage_path('app/fixtures/fue_arrivals.sample.json'),

    // ajustes del scraper real
    'scraper' => [
        'base_url'   => env('AENA_BASE_URL', 'https://www.aena.es'),
        'timeout'    => env('AENA_TIMEOUT', 15),
        'retries'    => env('AENA_RETRIES', 2),
        'user_agent' => env('AENA_UA', 'TaxixiFlightsBot/1.0 (+contact@taxixi.es)'),
    ],

    // tabla rápida de TZ (para normalización; ya la usas en UpsertFlightService)
    'airports' => [
        'FUE' => 'Atlantic/Canary',
        'LPA' => 'Atlantic/Canary',
        'TFN' => 'Atlantic/Canary',
        'TFS' => 'Atlantic/Canary',
        'MAD' => 'Europe/Madrid',
        'BCN' => 'Europe/Madrid',
    ],
];
