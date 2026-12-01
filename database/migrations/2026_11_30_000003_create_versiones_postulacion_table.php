<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Versiones enviadas, inmutables (FR-008, R-84 a R-86, data-model.md §versiones_postulacion).
 * `UNIQUE (postulacion_id, revision)` hace idempotente el envío y `UNIQUE (postulacion_id,
 * numero)` detecta otro envío desde otra ventana (R-83). Sin `updated_at`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('versiones_postulacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('postulacion_id')->constrained('postulaciones')->restrictOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->unsignedInteger('revision');
            $table->foreignId('puesto_id')->constrained('puestos')->restrictOnDelete();
            $table->dateTime('enviada_en', 6);
            $table->json('contenido');
            $table->char('huella_expediente', 64);
            $table->char('sello', 64)->nullable();
            $table->string('ip', 45);
            $table->boolean('bonificacion_discapacidad')->default(false);
            $table->boolean('bonificacion_ffaa')->default(false);
            $table->string('constancia_clave', 255)->nullable();
            $table->dateTime('constancia_generada_en', 6)->nullable();
            $table->unsignedInteger('constancia_bytes')->nullable();
            $table->dateTime('created_at', 6);

            $table->unique(['postulacion_id', 'numero']);
            $table->unique(['postulacion_id', 'revision']);
        });

        DB::statement('ALTER TABLE versiones_postulacion ADD CONSTRAINT versiones_postulacion_numero_check CHECK (numero >= 1)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('versiones_postulacion');
    }
};
