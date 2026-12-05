<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Qué sustentos forman cada versión enviada (R-87, data-model.md §version_sustento). Pivote sin
 * modelo ni `tenant_id`: siempre se llega desde una versión o un sustento ya filtrados por el
 * Global Scope. Se escribe solo en la transacción del envío.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('version_sustento', function (Blueprint $table) {
            $table->foreignId('version_postulacion_id')->constrained('versiones_postulacion')->restrictOnDelete();
            $table->foreignId('sustento_id')->constrained('sustentos')->restrictOnDelete();

            $table->primary(['version_postulacion_id', 'sustento_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('version_sustento');
    }
};
