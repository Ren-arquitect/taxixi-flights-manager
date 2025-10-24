<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // 1) Añadir columnas si faltan
        Schema::table('flights', function (Blueprint $t) {
            if (!Schema::hasColumn('flights', 'phase')) {
                $t->string('phase', 50)->nullable()->after('status');
            }
            if (!Schema::hasColumn('flights', 'scraped_at')) {
                $t->dateTime('scraped_at')->nullable()->after('actual_at');
            }
            if (!Schema::hasColumn('flights', 'belt_or_gate')) {
                $t->string('belt_or_gate', 32)->nullable()->after('airport');
            }
        });

        // 2) Crear índice único si no existe (sin Doctrine)
        $exists = DB::table('information_schema.statistics')
            ->whereRaw('table_schema = DATABASE()')
            ->where('table_name', 'flights')
            ->where('index_name', 'flights_airport_type_slot_key_unique')
            ->exists();

        if (! $exists) {
            Schema::table('flights', function (Blueprint $t) {
                // Ajusta los campos si tu upsert usa otra combinación
                $t->unique(['airport', 'type', 'slot_key'], 'flights_airport_type_slot_key_unique');
            });
        }
    }

    public function down(): void
    {
        // Quitar columnas (si existen) e índice
        Schema::table('flights', function (Blueprint $t) {
            if (Schema::hasColumn('flights', 'phase')) {
                $t->dropColumn('phase');
            }
            if (Schema::hasColumn('flights', 'scraped_at')) {
                $t->dropColumn('scraped_at');
            }
            if (Schema::hasColumn('flights', 'belt_or_gate')) {
                $t->dropColumn('belt_or_gate');
            }
            try { $t->dropUnique('flights_airport_type_slot_key_unique'); } catch (\Throwable $e) {}
        });
    }
};
