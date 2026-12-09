<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marca «cumple» o «no cumple» de cada requisito en una evaluación (FR-005, data-model.md
 * §marcas_requisito). Que el requisito sea del puesto de la evaluación lo comprueba la acción.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('marcas_requisito', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('evaluacion_id')->constrained('evaluaciones')->restrictOnDelete();
            $table->foreignId('requisito_id')->constrained('requisitos')->restrictOnDelete();
            $table->boolean('cumple');
            $table->string('observacion', 1000)->nullable();
            $table->foreignId('marcado_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['evaluacion_id', 'requisito_id']);
        });

        DB::statement('ALTER TABLE marcas_requisito ADD CONSTRAINT marcas_requisito_observacion_check CHECK (cumple = 1 OR observacion IS NOT NULL)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('marcas_requisito');
    }
};
