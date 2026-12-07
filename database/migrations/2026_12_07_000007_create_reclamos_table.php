<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reclamos de los postulantes (FR-030, FR-031, data-model.md §reclamos). Un reclamo por
 * postulante y publicación; se resuelve una sola vez con un `UPDATE` condicional.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reclamos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->foreignId('publicacion_id')->constrained('publicaciones')->restrictOnDelete();
            $table->foreignId('postulacion_id')->constrained('postulaciones')->restrictOnDelete();
            $table->string('texto', 3000)->nullable();
            $table->dateTime('presentado_en', 6);
            $table->string('estado', 10)->default('presentado');
            $table->string('respuesta', 3000)->nullable();
            $table->foreignId('resuelto_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('resuelto_en', 6)->nullable();
            $table->timestamps();

            $table->unique(['publicacion_id', 'postulacion_id']);
            $table->index(['convocatoria_id', 'estado']);
        });

        DB::statement("ALTER TABLE reclamos ADD CONSTRAINT reclamos_resolucion_check CHECK ((estado = 'presentado') = (resuelto_en IS NULL))");
        DB::statement("ALTER TABLE reclamos ADD CONSTRAINT reclamos_respuesta_check CHECK (estado = 'presentado' OR respuesta IS NOT NULL)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reclamos');
    }
};
