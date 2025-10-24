<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\AenaScraper;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class FetchAenaFlights extends Command
{
    protected $signature = 'flights:fetch-aena {airport} {type=arrivals}';
    protected $description = 'Fetch flights from AENA and upsert into flights table';

    public function handle(AenaScraper $scraper): int
    {
        try {
            $airport = strtoupper((string) $this->argument('airport'));
            $typeArg = strtolower((string) $this->argument('type'));
            $type = in_array($typeArg, ['arrivals','departures'], true) ? $typeArg : 'arrivals';

            // 1) Obtener datos desde el scraper
            $items = $scraper->fetch($airport, $type);

            // 2) Marca de tiempo del batch
            $now = Carbon::now()->seconds(0);
            $nowStr = $now->toDateTimeString();

            // 3) Normalizar filas para upsert
            $rows = [];
            foreach ($items as $r) {
                $scheduled = $r['scheduled_at'] ?? null;
                $estimated = $r['estimated_at'] ?? null;
                $actual    = $r['actual_at']    ?? null;

                // slot_key estable: evita NULL usando estimated_at si falta scheduled_at
                $slotKey = ($r['airport'] ?? '') . '|' .
                           ($r['type'] ?? '')    . '|' .
                           (trim((string)($r['flight_no'] ?? ''))) . '|' .
                           (string) (($scheduled ?: $estimated) ?? '');

                $rows[] = [
                    'airport'      => $r['airport'],
                    'type'         => $r['type'],
                    'flight_no'    => $r['flight_no'],
                    'airline'      => $r['airline'] ?? null,
                    'airline_logo' => $r['airline_logo'] ?? null,
                    'origin'       => $r['origin'] ?? null,

                    'scheduled_at' => $scheduled,
                    'estimated_at' => $estimated ?: $scheduled,
                    'actual_at'    => $actual,

                    'status'       => $r['status'] ?? null,
                    'phase'        => $r['phase']  ?? null,
                    'belt_or_gate' => $r['belt_or_gate'] ?? null,

                    'slot_key'     => $slotKey,

                    'scraped_at'   => $nowStr,
                    'updated_at'   => $nowStr,
                ];
            }

            // 4) Upsert por slot_key (debe existir UNIQUE en BD)
            if (!empty($rows)) {
                DB::table('flights')->upsert(
                    $rows,
                    ['slot_key'],
                    [
                        'estimated_at','actual_at',
                        'origin','airline','airline_logo',
                        'status','phase','belt_or_gate',
                        'scraped_at','updated_at'
                    ]
                );
            }

            $this->info("[$airport/$type] upserted=".(count($rows))." at ".$nowStr);
            return self::SUCCESS;

        } catch (\Throwable $e) {
            $this->error('FetchAenaFlights failed: '.$e->getMessage());
            $this->line($e->getTraceAsString());
            return self::FAILURE;
        }
    }
}
