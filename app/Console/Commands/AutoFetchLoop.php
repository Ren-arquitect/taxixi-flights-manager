<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Carbon\Carbon;

class AutoFetchLoop extends Command
{
    /**
     * Nombre y firma del comando de consola.
     */
    protected $signature = 'flights:auto-fetch';

    /**
     * Descripción del comando.
     */
    protected $description = 'Ejecuta automáticamente el fetch de AENA en bucle infinito con pausa entre ejecuciones.';

    /**
     * Lógica principal del comando.
     */
    public function handle()
    {
        $this->info('🟢 Iniciando bucle automático de actualización de vuelos AENA...');

        while (true) {
            $now = Carbon::now('Atlantic/Canary')->format('Y-m-d H:i:s');
            $this->info("⏰ Iniciando fetch a las {$now}");

            try {
                // Llegadas
                Artisan::call('flights:fetch-aena', [
                    'airport' => 'FUE',
                    'type' => 'arrivals',
                ]);
                $this->info('✅ Llegadas actualizadas correctamente.');

                // Salidas
                Artisan::call('flights:fetch-aena', [
                    'airport' => 'FUE',
                    'type' => 'departures',
                ]);
                $this->info('✅ Salidas actualizadas correctamente.');
            } catch (\Throwable $e) {
                $this->error('❌ Error al ejecutar el fetch: ' . $e->getMessage());
            }

            $this->info("🕒 Esperando 20 minutos antes del próximo ciclo...\n");
            sleep(1200); // 1200 segundos = 20 minutos
        }
    }
}
