<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

    public function up(): void
    {
        if (!Schema::hasTable('flights')) {
            Schema::create('flights', function (Blueprint $t) {
                $t->bigIncrements('id');

                $t->string('airport', 8)->index();                  // FUE
                $t->enum('type', ['arrivals','departures'])->index();

                $t->string('flight_no', 20)->nullable()->index();
                $t->string('airline', 120)->nullable();
                $t->string('airline_logo', 255)->nullable();         // ya incluida

                $t->string('origin', 120)->nullable();
                $t->string('destination', 120)->nullable();

                $t->dateTime('scheduled_at')->nullable()->index();
                $t->dateTime('estimated_at')->nullable()->index();
                $t->dateTime('actual_at')->nullable()->index();      // ya incluida

                $t->string('fase', 50)->nullable();
                $t->string('fase_raw', 100)->nullable();
                $t->string('status', 50)->nullable();

                $t->string('slot_key', 120)->nullable()->index();    // si usas slotkey
                $t->string('aena_id', 100)->nullable()->index();

                $t->timestamp('archived_at')->nullable()->index();   // para “archivar”

                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('flights');
    }
};
