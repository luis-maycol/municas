<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Actas de etapa, inmutables salvo las columnas del PDF y del escaneo, que pasan una vez de
 * nulo a valor (data-model.md §actas). Sin `updated_at`. La de mayor `numero` de su etapa es la
 * última; es vigente si su huella coincide con la de los resultados actuales (FR-022).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('actas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('convocatoria_id')->constrained('convocatorias')->restrictOnDelete();
            $table->string('etapa', 12);
            $table->unsignedSmallInteger('numero');
            $table->json('resultados');
            $table->char('huella_resultados', 64);
            $table->foreignId('generada_por')->constrained('users')->restrictOnDelete();
            $table->dateTime('generada_en', 6);
            $table->string('pdf_clave', 255)->nullable();
            $table->unsignedInteger('pdf_bytes')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->dateTime('pdf_generado_en', 6)->nullable();
            $table->foreignId('escaneo_documento_id')->nullable()->constrained('documentos_convocatoria')->restrictOnDelete();
            $table->dateTime('created_at', 6);

            $table->unique(['convocatoria_id', 'etapa', 'numero']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('actas');
    }
};
