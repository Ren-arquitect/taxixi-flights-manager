<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CleanupFlights extends Command
{
    protected $signature = 'flights:cleanup
        {--days=14 : Borrar vuelos con best_at anterior a N días}
        {--pad-hours=6 : Horas de acolchado para no borrar lo muy reciente}
        {--airport= : IATA (ej. FUE). Si no se indica, todos}
        {--type= : arrivals|departures. Si no se indica, ambos}
        {--dry-run : Muestra cuántos borraría sin borrar}
        {--force : Desactiva confirmación interactiva}';

    protected $description = 'Borra vuelos antiguos de la tabla flights usando la columna virtual best_at (actual>estimated>scheduled).';

    public function handle(): int
    {
        $days     = (int) $this->option('days');
        $padHours = (int) $this->option('pad-hours');
        $airport  = $this->option('airport');
        $type     = $this->option('type');
        $dryRun   = (bool)$this->option('dry-run');

        // Zona horaria “verdad de negocio”
        $tz = config('app.timezone', 'Atlantic/Canary');
        $now = Carbon::now($tz);
        $cut = (clone $now)->subDays($days)->subHours($padHours);

        // Expresión “best_at” (reutilizable en consultas)
        $bestExpr = DB::raw('COALESCE(actual_at, estimated_at, scheduled_at)');

        // Base query
        $q = DB::table('flights')->where($bestExpr, '<', $cut->toDateTimeString());

        if ($airport) {
            $q->where('airport', strtoupper($airport));
        }
        if ($type) {
            $type = strtolower($type);
            if (!in_array($type, ['arrivals','departures'], true)) {
                $this->error('El --type debe ser arrivals o departures');
                return self::FAILURE;
            }
            $q->where('type', $type);
        }

        // Contar primero
        $toDelete = (clone $q)->count();
        $this->info(sprintf(
            'Criterio: best_at < %s (days=%d, pad=%dh) %s %s → %d filas',
            $cut->toDateTimeString(),
            $days, $padHours,
            $airport ? "airport=$airport" : '',
            $type ? "type=$type" : '',
            $toDelete
        ));

        if ($toDelete === 0) {
            $this->line('Nada que borrar.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn('Dry-run activado: no se realizarán borrados.');
            return self::SUCCESS;
        }

        if (!$this->option('force')) {
            if (!$this->confirm("¿Borrar definitivamente {$toDelete} filas?", false)) {
                $this->line('Cancelado.');
                return self::SUCCESS;
            }
        }

        // Borrado por lotes para no bloquear
        $deleted = 0;
        $batch = 5000;

        // chunkById requiere PK numérica; si no, hacemos chunks por offset
        do {
            $sub = (clone $q)->limit($batch)->pluck('id');
            $count = $sub->count();
            if ($count === 0) break;

            $deleted += DB::table('flights')->whereIn('id', $sub)->delete();
            $this->line("Borradas {$count} filas… total={$deleted}");
        } while ($count === $batch);

        $this->info("Hecho. Total borradas: {$deleted}");
        return self::SUCCESS;
    }
}
