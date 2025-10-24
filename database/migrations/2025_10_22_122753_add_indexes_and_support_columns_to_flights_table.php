<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('flights', function (Blueprint $table) {
            if (!Schema::hasColumn('flights','service_date')) {
                $table->date('service_date')->nullable()->index(); // fecha operativa local
            }
            if (!Schema::hasColumn('flights','airport_tz')) {
                $table->string('airport_tz', 64)->nullable();
            }
            if (!Schema::hasColumn('flights','source_hash')) {
                $table->string('source_hash', 64)->nullable()->index();
            }
            $table->index(['airport','type','service_date'], 'flights_airport_type_date_idx');
            $table->index(['flight_no','service_date'], 'flights_no_date_idx');
            $table->index('archived_at', 'flights_archived_idx');
        });
    }

    public function down(): void {
        Schema::table('flights', function (Blueprint $table) {
            $table->dropIndex('flights_airport_type_date_idx');
            $table->dropIndex('flights_no_date_idx');
            $table->dropIndex('flights_archived_idx');
            if (Schema::hasColumn('flights','service_date')) $table->dropColumn('service_date');
            if (Schema::hasColumn('flights','airport_tz')) $table->dropColumn('airport_tz');
            if (Schema::hasColumn('flights','source_hash')) $table->dropColumn('source_hash');
        });
    }
};
