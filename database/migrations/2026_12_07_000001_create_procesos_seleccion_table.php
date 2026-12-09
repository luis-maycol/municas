<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila de exclusión mutua por convocatoria (R-100, data-model.md §procesos_seleccion). Se crea
 * con `createOrFirst` y se bloquea con `lockForUpdate()` en toda escritura de la feature; así
 * nunca se bloquea la convocatoria (Regla 2).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('procesos_seleccion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->timestamps();

            $table->unique('convocatoria_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('procesos_seleccion');
    }
};
