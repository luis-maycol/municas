<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aceptaciones de declaraciones juradas, formatos y consentimiento, inmutables (FR-019 a
 * FR-021, R-89, data-model.md §aceptaciones). `referencia_id` es una columna generada sin nulos
 * para que el `UNIQUE` funcione: MySQL no considera duplicadas las filas con `NULL`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('aceptaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('version_postulacion_id')->constrained('versiones_postulacion')->restrictOnDelete();
            $table->foreignId('postulante_id')->constrained('postulantes')->restrictOnDelete();
            $table->string('tipo', 25);
            $table->foreignId('texto_legal_id')->nullable()->constrained('textos_legales')->restrictOnDelete();
            $table->foreignId('documento_convocatoria_id')->nullable()->constrained('documentos_convocatoria')->restrictOnDelete();
            $table->char('sha256_contenido', 64);
            $table->unsignedBigInteger('referencia_id')->storedAs('COALESCE(texto_legal_id, documento_convocatoria_id)');
            $table->dateTime('aceptada_en', 6);
            $table->string('ip', 45);

            $table->unique(['version_postulacion_id', 'tipo', 'referencia_id']);
        });

        DB::statement("ALTER TABLE aceptaciones ADD CONSTRAINT aceptaciones_formato_documento_check CHECK ((tipo = 'formato_convocatoria') = (documento_convocatoria_id IS NOT NULL))");
        DB::statement("ALTER TABLE aceptaciones ADD CONSTRAINT aceptaciones_formato_texto_check CHECK ((tipo = 'formato_convocatoria') = (texto_legal_id IS NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('aceptaciones');
    }
};
