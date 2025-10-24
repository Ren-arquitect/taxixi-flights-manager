<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FlightsArchiveOld extends Command
{
    protected $signature = 'flights:archive-old {--minutes=60} {--airport=} {--type=}';
    protected $description = 'Marca como archivados (archived_at) los vuelos cuyo best_at < NOW()-:minutes.';

    public function handle(): int
    {
        $minutes = (int)$this->option('minutes') ?: 60;
        $airport = $this->option('airport');
        $type    = $this->option('type'); // arrivals|departures|null

        // best_at = COALESCE(actual_at, estimated_at, scheduled_at)
        $where = "COALESCE(`actual_at`,`estimated_at`,`scheduled_at`) < (NOW() - INTERVAL {$minutes} MINUTE)";

        $q = DB::table('flights')->whereNull('archived_at')->whereRaw($where);

        if ($airport) $q->where('airport', strtoupper($airport));
        if ($type)    $q->where('type', $type);

        $affected = $q->update(['archived_at' => now(), 'updated_at' => now()]);

        $this->info("Archivados: {$affected} (>{$minutes} min).");
        return self::SUCCESS;
    }
}
