<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Console\Scheduling\Schedule;


return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',  
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Aquí puedes registrar rutas adicionales si las necesitas
        }
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Registra aquí tus middlewares globales / de grupo si hace falta
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Manejo centralizado de excepciones si lo necesitas
    })
    ->withSchedule(function (Schedule $schedule) {
        // Pull AENA cada 10 minutos (ejemplo para FUE)
        $schedule->command('aena:pull FUE --source=scheduler')
            ->everyTenMinutes()
            ->withoutOverlapping()
            ->onOneServer()
            ->runInBackground();

        // Archivado automático (ya lo tenías)
        $schedule->command('flights:archive-old')
            ->everyMinute()
            ->runInBackground();
    })
    ->create();
