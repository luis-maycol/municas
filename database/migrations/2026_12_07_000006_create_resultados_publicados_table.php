<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Una fila por postulación evaluada y por publicación, inmutable (FR-026, FR-027, data-model.md
 * §resultados_publicados). `publico` lleva lo que ve cualquiera; `detalle`, solo el postulante.
 * Sin `updated_at`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('resultados_publicados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('publicacion_id')->constrained('publicaciones')->restrictOnDelete();
            $table->foreignId('postulacion_id')->constrained('postulaciones')->restrictOnDelete();
            $table->foreignId('puesto_id')->constrained('puestos')->restrictOnDelete();
            $table->unsignedSmallInteger('posicion');
            $table->char('codigo', 10);
            $table->string('nombres', 200)->nullable();
            $table->string('dni_parcial', 12);
            $table->string('resultado', 30);
            $table->unsignedSmallInteger('orden_merito')->nullable();
            $table->json('publico');
            $table->json('detalle')->nullable();
            $table->boolean('puede_reclamar')->default(false);
            $table->dateTime('created_at', 6);

            $table->unique(['publicacion_id', 'postulacion_id']);
            $table->index(['publicacion_id', 'puesto_id', 'posicion']);
            $table->index(['postulacion_id', 'publicacion_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resultados_publicados');
    }
};
