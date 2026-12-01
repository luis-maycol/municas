<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metadatos de los PDF del postulante (FR-014 a FR-017, R-87, Regla 4, data-model.md
 * §sustentos). El archivo vive en el disco `archivos` bajo `clave`, nunca en la BD. Cada
 * sustento tiene exactamente un destino: un requisito o una bonificación.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sustentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('postulacion_id')->constrained('postulaciones')->restrictOnDelete();
            $table->foreignId('requisito_id')->nullable()->constrained('requisitos')->restrictOnDelete();
            $table->string('bonificacion', 20)->nullable();
            $table->string('nombre', 150);
            $table->string('clave', 255)->unique();
            $table->unsignedInteger('tamano_declarado_bytes');
            $table->char('sha256_declarado', 64);
            $table->string('estado', 12)->default('pendiente');
            $table->unsignedInteger('tamano_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->unsignedSmallInteger('paginas')->nullable();
            $table->string('motivo_rechazo', 255)->nullable();
            $table->dateTime('subido_en', 6)->nullable();
            $table->dateTime('verificado_en', 6)->nullable();
            $table->dateTime('desvinculado_en', 6)->nullable();
            $table->dateTime('borrado_en', 6)->nullable();
            $table->timestamps();

            $table->index(['postulacion_id', 'desvinculado_en']);
            $table->index(['tenant_id', 'estado', 'borrado_en']);
        });

        DB::statement('ALTER TABLE sustentos ADD CONSTRAINT sustentos_destino_check CHECK ((requisito_id IS NULL) <> (bonificacion IS NULL))');
        // Tope de plataforma de 50 MB; el límite efectivo (10 MB) es `sustento_max_bytes`.
        DB::statement('ALTER TABLE sustentos ADD CONSTRAINT sustentos_tamano_check CHECK (tamano_declarado_bytes BETWEEN 1 AND 52428800)');
        DB::statement("ALTER TABLE sustentos ADD CONSTRAINT sustentos_verificado_check CHECK (estado <> 'verificado' OR (sha256 IS NOT NULL AND tamano_bytes IS NOT NULL AND sha256 = sha256_declarado))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sustentos');
    }
};
