<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Helper para saber si existe un índice
        $hasIndex = function (string $table, string $index) {
            $res = DB::selectOne('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$index]);
            return $res !== null;
        };

        Schema::table('flights', function (Blueprint $table) use ($hasIndex) {
            if (!$hasIndex('flights', 'flights_airport_type_date_idx')) {
                $table->index(['airport','type','service_date'], 'flights_airport_type_date_idx');
            }
            if (!$hasIndex('flights', 'flights_archived_idx')) {
                $table->index('archived_at', 'flights_archived_idx');
            }

            // UNIQUE (airport, type, flight_no, service_date)
            if (!DB::selectOne("SHOW INDEX FROM flights WHERE Key_name = 'flights_unique_key'")) {
                // En MySQL, unique con Blueprint puede chocar si hay nulls; usamos SQL directo por seguridad.
                DB::statement('ALTER TABLE flights ADD UNIQUE INDEX flights_unique_key (airport, type, flight_no, service_date)');
            }
        });

        Schema::table('flight_updates', function (Blueprint $table) use ($hasIndex) {
            if (!$hasIndex('flight_updates', 'flight_updates_flight_id_idx')) {
                $table->index('flight_id', 'flight_updates_flight_id_idx');
            }
        });

        Schema::table('aena_payloads', function (Blueprint $table) use ($hasIndex) {
            if (!$hasIndex('aena_payloads', 'aena_payloads_ingestion_id_idx')) {
                $table->index('ingestion_id', 'aena_payloads_ingestion_id_idx');
            }
        });
    }

    public function down(): void
    {
        $dropIndexIfExists = function (string $table, string $index) {
            if (DB::selectOne('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$index])) {
                DB::statement('ALTER TABLE '.$table.' DROP INDEX '.$index);
            }
        };

        // flights
        $dropIndexIfExists('flights', 'flights_airport_type_date_idx');
        $dropIndexIfExists('flights', 'flights_archived_idx');
        $dropIndexIfExists('flights', 'flights_unique_key');

        // flight_updates
        $dropIndexIfExists('flight_updates', 'flight_updates_flight_id_idx');

        // aena_payloads
        $dropIndexIfExists('aena_payloads', 'aena_payloads_ingestion_id_idx');
    }
};
