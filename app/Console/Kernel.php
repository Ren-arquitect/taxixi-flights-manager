<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Registro manual de comandos personalizados.
     *
     * @var array<class-string>
     */
    protected $commands = [
        \App\Console\Commands\FetchAenaFlights::class,
        \App\Console\Commands\AutoFetchLoop::class, // 👈 nuevo comando de bucle automático
    ];

    /**
     * Definición del planificador (scheduler) de tareas.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Usamos bootstrap/app.php -> withSchedule(...)
    // (dejar vacío para no duplicar)
    }

    /**
     * Registro automático de comandos en app/Console/Commands.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
    // app/Http/Kernel.php (array $middlewareAliases)
protected $middlewareAliases = [
    // ...
    'api.key' => \App\Http\Middleware\RequireApiKey::class,
];

}
