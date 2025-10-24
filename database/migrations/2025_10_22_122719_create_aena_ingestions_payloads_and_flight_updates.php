<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('aena_ingestions', function (Blueprint $table) {
            $table->id();
            $table->string('source')->default('scraper'); // scraper|api
            $table->string('airport')->index();
            $table->dateTime('fetched_at'); // UTC
            $table->unsignedInteger('count')->default(0);
            $table->string('hash', 64)->nullable(); // hash del lote
            $table->timestamps();
        });

        Schema::create('aena_payloads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingestion_id')->constrained('aena_ingestions')->cascadeOnDelete();
            $table->string('flight_key')->index(); // airport+type+flight_no+service_date
            $table->json('raw');                   // TODO: guarda TODO lo que venga de AENA
            $table->string('raw_hash', 64)->index();
            $table->string('material_hash', 64)->index();
            $table->timestamps();
        });

        Schema::create('flight_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flight_id')->constrained('flights')->cascadeOnDelete();
            $table->json('changed_fields'); // ["status","estimated_at",...]
            $table->json('prev');
            $table->json('next');
            $table->dateTime('source_at')->nullable(); // hora reportada por AENA si la tenemos
            $table->timestamps();

            $table->index(['flight_id','created_at']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('flight_updates');
        Schema::dropIfExists('aena_payloads');
        Schema::dropIfExists('aena_ingestions');
    }
};
