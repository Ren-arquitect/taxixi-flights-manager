<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerateErdWithExt extends Command
{
    protected $signature = 'dev:erd {--format=png : Format of the diagram (png, svg, pdf)} {--output=storage/app/erd : Output path without extension}';
    protected $description = 'Generate ER diagram with correct extension automatically';

    public function handle()
    {
        $format = $this->option('format');
        $output = $this->option('output');

        // Agrega la extensión si no la tiene
        if (!str_ends_with($output, ".$format")) {
            $output .= ".$format";
        }

        $this->info("→ Generando ERD en formato [$format]...");
        $this->call('generate:erd', [
            '--format' => $format,
            'filename' => $output,
        ]);

        $this->info("✅ Diagrama generado correctamente en: $output");
        return 0;
    }
}
