<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comité de selección con vigencia (FR-013, FR-014, R-75, data-model.md §comite_miembros). Un
 * reemplazo cierra la fila con `reemplazado_en` y crea otra: las columnas generadas
 * `cargo_vigente` y `usuario_vigente`, nulas en las filas reemplazadas, con `UNIQUE` junto a la
 * convocatoria, impiden dos personas vigentes en un cargo y una persona vigente en dos cargos.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('comite_miembros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('cargo', 30);
            $table->string('resolucion_numero', 80);
            $table->date('resolucion_fecha');
            $table->dateTime('reemplazado_en', 6)->nullable();
            $table->string('cargo_vigente', 30)->nullable()->storedAs('IF(reemplazado_en IS NULL, cargo, NULL)');
            $table->unsignedBigInteger('usuario_vigente')->nullable()->storedAs('IF(reemplazado_en IS NULL, user_id, NULL)');
            $table->timestamps();

            $table->unique(['convocatoria_id', 'cargo_vigente']);
            $table->unique(['convocatoria_id', 'usuario_vigente']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comite_miembros');
    }
};
