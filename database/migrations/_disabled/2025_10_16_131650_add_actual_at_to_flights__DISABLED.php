<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('flights', function (Blueprint $table) {
            if (!Schema::hasColumn('flights', 'actual_at')) {
                $table->dateTime('actual_at')->nullable()->index();
            }
        });
    }
    public function down(): void
    {
        // SQLite no soporta drop column fácilmente; lo dejamos vacío.
    }
};
