<?php

namespace App\Console\Commands;

use App\Models\AenaIngestion;
use App\Models\AenaPayload;
use App\Services\AenaFetcher;
use App\Services\UpsertFlightService;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AenaPull extends Command
{
    protected $signature = 'aena:pull 
        {airport : Código IATA del aeropuerto (ej: FUE)} 
        {--type= : arrivals|departures (opcional)}
        {--source=scraper : Origen de datos (scraper|api|scheduler)} 
        {--raw= : Ruta a un .json para pruebas (omite fetcher)}';

    protected $description = 'Pull de vuelos AENA: ingesta cruda + upsert selectivo + histórico de cambios';

    public function handle(AenaFetcher $fetcher, UpsertFlightService $upserter): int
    {
        $airport = strtoupper($this->argument('airport'));
        $type = $this->option('type') ?: null;
        $source = $this->option('source') ?? 'scraper';

        // 1) Obtener datos crudos
if ($rawPath = $this->option('raw')) {
    $this->info("Usando payload local: {$rawPath}");
    $json = json_decode(file_get_contents($rawPath), true) ?: [];
    $payload = [
        'items' => is_array($json) ? $json : Arr::get($json, 'items', []),
        'fetched_at' => Carbon::now('UTC'),
    ];
} else {
    $this->info("Consultando fetcher [$source] para {$airport}" . ($type ? " ({$type})" : ''));
    $payload = $fetcher->fetch($airport, $type);
}

$items = $payload['items'] ?? [];
$fetchedAt = ($payload['fetched_at'] ?? Carbon::now('UTC'))->clone()->utc();

// 2) Crear registro de ingesta
$ingestion = AenaIngestion::create([
    'source'     => $source,
    'airport'    => $airport,
    'fetched_at' => $fetchedAt,
    'count'      => count($items),
    'hash'       => hash('sha256', json_encode($items, JSON_UNESCAPED_UNICODE)),
]);

$this->info("Ingesta #{$ingestion->id} → " . count($items) . " items");

// 3) Procesar cada vuelo
$created = 0; $updated = 0; $skipped = 0;

foreach ($items as $item) {
    $before = microtime(true);

    // Normaliza (ajusta a tu scraper si hace falta)
    $norm = $this->normalize($item, $airport, $type);

    // Guarda payload crudo auxiliar (por si aún no lo tienes aquí)
    AenaPayload::create([
        'ingestion_id'  => $ingestion->id,
        'flight_key'    => $this->buildFlightKey($norm),
        'raw'           => $item,
        'raw_hash'      => hash('sha256', json_encode($item, JSON_UNESCAPED_UNICODE)),
        'material_hash' => hash('sha256', json_encode($this->materialFromNormalized($norm), JSON_UNESCAPED_UNICODE)),
    ]);

    // Upsert (¡ahora devuelve ['flight','action','changed']!)
    $result  = $upserter->upsert(array_merge($norm, [
        'scraped_at' => $fetchedAt,
    ]));

    $flight  = $result['flight'];
    $action  = $result['action'];
    $changed = $result['changed'] ?? [];
    $elapsed = (int) ((microtime(true) - $before) * 1000);

    switch ($action) {
        case 'created':
            $created++;
            $this->line(" + created {$flight->flight_no} ({$elapsed}ms)");
            break;
        case 'updated':
            $updated++;
            $this->line(" * updated {$flight->flight_no}" . (count($changed) ? ' ['.implode(',', $changed).']' : '') . " ({$elapsed}ms)");
            break;
        default:
            $skipped++;
            break;
    }
}

// 4) Resumen
$this->info("DONE → created: {$created}, updated: {$updated}, skipped: {$skipped}");
return self::SUCCESS;

    }

    /**
     * Convierte payload crudo en nuestro naming (ajusta los índices a tu scraper).
     */
    private function normalize(array $raw, string $airport, ?string $type): array
    {
        // Mapea campos típicos; si tu scraper usa otros keys, cámbialos aquí.
        return [
            'airport'      => $airport,
            'airport_tz'   => $this->guessAirportTz($airport),
            'type'         => $type ?? ($raw['type'] ?? null), // arrivals|departures
            'flight_no'    => $raw['flight_no']    ?? ($raw['flight'] ?? null),
            'airline'      => $raw['airline']      ?? null,
            'origin'       => $raw['origin']       ?? null,
            'destination'  => $raw['destination']  ?? null,
            'scheduled_at' => $raw['scheduled_at'] ?? ($raw['scheduled'] ?? null),
            'estimated_at' => $raw['estimated_at'] ?? ($raw['estimated'] ?? null),
            'actual_at'    => $raw['actual_at']    ?? ($raw['actual'] ?? null),
            'status'       => $raw['status']       ?? ($raw['state'] ?? null),
            'phase'        => $raw['phase']        ?? ($raw['fase'] ?? null),
            'belt_or_gate' => $raw['belt_or_gate'] ?? ($raw['belt'] ?? $raw['gate'] ?? null),
            'terminal'     => $raw['terminal']     ?? null,
            'aena_id'      => $raw['aena_id']      ?? ($raw['id'] ?? null),
        ];
    }

    private function materialFromNormalized(array $norm): array
    {
        return Arr::only($norm, [
            'airport','type','flight_no','airline','origin','destination',
            'scheduled_at','estimated_at','actual_at','status','phase',
            'belt_or_gate','terminal','aena_id',
        ]);
    }

    private function hashesFor(array $raw, array $material): array
    {
        return [
            'raw_hash'      => hash('sha256', json_encode($raw, JSON_UNESCAPED_UNICODE)),
            'material_hash' => hash('sha256', json_encode($material, JSON_UNESCAPED_UNICODE)),
        ];
    }

    private function buildFlightKey(array $norm): string
    {
        // service_date según scheduled_at y tz
        $scheduled = $norm['scheduled_at'] ? Carbon::parse($norm['scheduled_at'])->utc() : null;
        $serviceDate = $scheduled
            ? $scheduled->copy()->setTimezone($norm['airport_tz'])->toDateString()
            : Carbon::now('UTC')->setTimezone($norm['airport_tz'])->toDateString();

        return implode('|', [
            $norm['airport'] ?? 'UNK',
            $norm['type'] ?? 'UNK',
            $norm['flight_no'] ?? 'UNK',
            $serviceDate,
        ]);
    }

    private function guessAirportTz(string $airport): string
    {
        return [
            'FUE' => 'Atlantic/Canary',
            'LPA' => 'Atlantic/Canary',
            'TFN' => 'Atlantic/Canary',
            'TFS' => 'Atlantic/Canary',
            'MAD' => 'Europe/Madrid',
            'BCN' => 'Europe/Madrid',
        ][$airport] ?? 'UTC';
    }
}
