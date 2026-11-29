<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Etapas evaluables de una convocatoria con su peso y sus puntajes (FR-011, data-model.md
 * §etapas_evaluacion). Que los dos pesos sumen 100 lo comprueba la acción.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('etapas_evaluacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->unsignedTinyInteger('peso_porcentaje');
            $table->decimal('puntaje_maximo', 5, 2);
            $table->decimal('puntaje_minimo', 5, 2);
            $table->timestamps();

            $table->unique(['convocatoria_id', 'tipo']);
        });

        DB::statement('ALTER TABLE etapas_evaluacion ADD CONSTRAINT etapas_evaluacion_peso_check CHECK (peso_porcentaje BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE etapas_evaluacion ADD CONSTRAINT etapas_evaluacion_maximo_check CHECK (puntaje_maximo > 0)');
        DB::statement('ALTER TABLE etapas_evaluacion ADD CONSTRAINT etapas_evaluacion_minimo_check CHECK (puntaje_minimo >= 0 AND puntaje_minimo <= puntaje_maximo)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('etapas_evaluacion');
    }
};
