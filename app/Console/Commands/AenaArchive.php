<?php

namespace App\Console\Commands;

use App\Models\Flight;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class AenaArchive extends Command
{
    protected $signature = 'aena:archive {--date=}';
    protected $description = 'Archiva vuelos completados (por defecto: ayer Europe/Madrid).';

    public function handle(): int
    {
        $tz = 'Europe/Madrid';
        $dateArg = $this->option('date');
        $target = $dateArg ? CarbonImmutable::parse($dateArg, $tz) : CarbonImmutable::now($tz)->subDay();

        $start = $target->startOfDay();
        $end   = $target->endOfDay();

        // Ajusta estados finales a tus valores reales
        $finalStatuses = ['Landed','Cancelled','Diverted','Arrived'];

        $q = Flight::query()
            ->whereNull('archived_at')
            ->whereBetween('scheduled_at', [$start, $end])
            ->where(function ($qq) use ($finalStatuses, $end) {
                $qq->whereIn('status', $finalStatuses)
                   ->orWhere('updated_at', '<=', $end->copy()->addHours(2)); // “por si acaso”
            });

        $count = 0;
        $q->orderBy('id')->chunkById(1000, function ($rows) use (&$count) {
            foreach ($rows as $f) {
                $f->archived_at = now();
                $f->save();
                $count++;
            }
        });

        $this->info("Archivados: {$count} vuelos de {$start->toDateString()}.");
        return self::SUCCESS;
    }
}
