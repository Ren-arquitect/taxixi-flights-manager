<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('flights', function (Blueprint $table) {
            // 1) Campo phase (si no existe)
            if (!Schema::hasColumn('flights', 'phase')) {
                $table->string('phase', 50)->nullable()->after('status');
            }
            // 2) slot_key para tener una clave única que no dependa de NULLs
            if (!Schema::hasColumn('flights', 'slot_key')) {
                $table->string('slot_key', 255)->nullable()->after('phase');
            }
        });

        // 3) Backfill slot_key con un valor estable
        //    Usamos estimated_at cuando scheduled_at es NULL, y '' si faltara todo
        DB::statement("
            UPDATE flights
            SET slot_key = 
                COALESCE(airport,'') || '|' ||
                COALESCE(type,'')    || '|' ||
                COALESCE(flight_no,'') || '|' ||
                COALESCE(scheduled_at, estimated_at, '')
        ");

        // 4) Índice único sobre slot_key (SQLite/MySQL lo soportan)
        Schema::table('flights', function (Blueprint $table) {
            $table->unique('slot_key', 'flights_slot_key_unique');
        });

        // 5) Backfill de phase a partir de status (solo donde esté vacío)
        //    Map mínimo equivalente al del scraper
        DB::statement("
            UPDATE flights
            SET phase = CASE UPPER(COALESCE(status,'')) 
                WHEN 'FLY' THEN 'EN_RUTA'
                WHEN 'LND' THEN 'ATERRIZANDO'
                WHEN 'IBK' THEN 'EN_TIERRA'
                WHEN 'FNL' THEN 'EN_TIERRA'
                WHEN 'INI' THEN 'EN_RUTA'
                WHEN 'BOR' THEN 'EN_TIERRA' -- no sabemos type aquí, mejor un valor seguro
                WHEN 'SCH' THEN 'PROGRAMADO'
                ELSE CASE 
                    WHEN UPPER(COALESCE(status,'')) LIKE '%ATERR%' THEN 'ATERRIZANDO'
                    WHEN UPPER(COALESCE(status,'')) LIKE '%VUELO%' THEN 'EN_RUTA'
                    WHEN UPPER(COALESCE(status,'')) LIKE '%PROGRAM%' THEN 'PROGRAMADO'
                    ELSE 'DESCONOCIDA'
                END
            END
            WHERE phase IS NULL OR phase = ''
        ");
    }

    public function down(): void
    {
        Schema::table('flights', function (Blueprint $table) {
            // quita unique primero
            try { $table->dropUnique('flights_slot_key_unique'); } catch (\Throwable $e) {}
            if (Schema::hasColumn('flights', 'slot_key')) $table->dropColumn('slot_key');
            if (Schema::hasColumn('flights', 'phase'))    $table->dropColumn('phase');
        });
    }
};
