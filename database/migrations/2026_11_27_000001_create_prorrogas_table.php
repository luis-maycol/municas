<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prórrogas del cierre de la postulación (FR-022 a FR-024, R-74, data-model.md §prorrogas). El
 * cierre solo sube: `CHECK cierre_nuevo > cierre_anterior` (FR-022). `reapertura` es verdadero
 * cuando la prórroga devolvió una convocatoria cerrada a postulación tras una suspensión
 * (FR-024). El motivo (máximo 1 000 caracteres, validado en la petición) vive aquí, no en la
 * auditoría.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('prorrogas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->dateTime('cierre_anterior', 6);
            $table->dateTime('cierre_nuevo', 6);
            $table->boolean('reapertura')->default(false);
            $table->text('motivo');
            $table->foreignId('documento_id')->constrained('documentos_convocatoria')->restrictOnDelete();
            $table->foreignId('comunicado_id')->constrained('comunicados')->restrictOnDelete();
            $table->foreignId('registrada_por')->constrained('users')->restrictOnDelete();
            $table->dateTime('registrada_en', 6);
            $table->timestamps();

            $table->index(['convocatoria_id', 'registrada_en']);
        });

        DB::statement('ALTER TABLE prorrogas ADD CONSTRAINT prorrogas_cierre_posterior_check CHECK (cierre_nuevo > cierre_anterior)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('prorrogas');
    }
};
