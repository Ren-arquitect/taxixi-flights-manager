<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('flights', function (Blueprint $table) {
            // URL absoluta al logo (p. ej. https://www.aena.es/sites/Satellite?....)
            $table->string('airline_logo')->nullable()->after('airline');
        });
    }

    public function down(): void {
        Schema::table('flights', function (Blueprint $table) {
            $table->dropColumn('airline_logo');
        });
    }
};
