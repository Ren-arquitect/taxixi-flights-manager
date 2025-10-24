<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('flights', function (Blueprint $table) {
            // Campos operativos del aeropuerto
            if (!Schema::hasColumn('flights', 'belt_or_gate')) {
                $table->string('belt_or_gate', 32)->nullable()->after('phase');
            }
            if (!Schema::hasColumn('flights', 'terminal')) {
                $table->string('terminal', 16)->nullable()->after('belt_or_gate');
            }

            // Identificador de origen AENA (opcional)
            if (!Schema::hasColumn('flights', 'aena_id')) {
                $table->string('aena_id', 64)->nullable()->after('terminal');
            }

            // Timestamps y soporte de sincronización
            if (!Schema::hasColumn('flights', 'scraped_at')) {
                $table->dateTime('scraped_at')->nullable()->after('aena_id');
            }
            if (!Schema::hasColumn('flights', 'airport_tz')) {
                $table->string('airport_tz', 64)->nullable()->after('scraped_at');
            }
            if (!Schema::hasColumn('flights', 'service_date')) {
                $table->date('service_date')->nullable()->after('airport_tz');
                $table->index(['airport','type','service_date'], 'flights_airport_type_date_idx');
                $table->index(['flight_no','service_date'], 'flights_no_date_idx');
            }
            if (!Schema::hasColumn('flights', 'source_hash')) {
                $table->string('source_hash', 64)->nullable()->after('service_date');
                $table->index('source_hash', 'flights_source_hash_idx');
            }

            // Ya lo solemos tener, pero por si acaso:
            if (!Schema::hasColumn('flights', 'archived_at')) {
                $table->dateTime('archived_at')->nullable()->after('source_hash');
                $table->index('archived_at', 'flights_archived_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('flights', function (Blueprint $table) {
            // No borramos columnas en down para evitar pérdidas accidentales.
            // Si quieres revertir, hazlo manualmente.
        });
    }
};
