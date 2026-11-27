<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metadatos de los PDF de una convocatoria (FR-015, R-67, data-model.md
 * §documentos_convocatoria). El archivo vive en el disco `archivos` bajo `clave`, nunca en la
 * BD (Regla 4). La columna generada `bases_vigentes` con `UNIQUE` garantiza unas solas bases
 * vigentes y verificadas por convocatoria.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('documentos_convocatoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->string('tipo', 30);
            $table->string('nombre', 150);
            $table->string('clave', 255)->unique();
            $table->unsignedInteger('tamano_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->string('motivo_rechazo', 255)->nullable();
            $table->foreignId('subido_por')->constrained('users')->restrictOnDelete();
            $table->dateTime('verificado_en', 6)->nullable();
            $table->dateTime('reemplazado_en', 6)->nullable();
            $table->unsignedTinyInteger('bases_vigentes')->nullable()->storedAs("IF(tipo = 'bases' AND estado = 'verificado' AND reemplazado_en IS NULL, 1, NULL)");
            $table->timestamps();

            $table->unique(['convocatoria_id', 'bases_vigentes']);
            $table->index(['convocatoria_id', 'tipo']);
            $table->index(['estado', 'created_at']);
        });

        // Tope de plataforma de 50 MB; el límite efectivo (10 MB) es `documento_max_bytes`.
        DB::statement('ALTER TABLE documentos_convocatoria ADD CONSTRAINT documentos_convocatoria_tamano_check CHECK (tamano_bytes <= 52428800)');
        DB::statement("ALTER TABLE documentos_convocatoria ADD CONSTRAINT documentos_convocatoria_verificado_check CHECK (estado <> 'verificado' OR (sha256 IS NOT NULL AND tamano_bytes IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documentos_convocatoria');
    }
};
