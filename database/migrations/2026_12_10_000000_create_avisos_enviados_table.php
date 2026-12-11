<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de los avisos por correo al postulante (FR-010, FR-011, R-119, data-model.md
 * §avisos_enviados), aditivo. El `UNIQUE (postulacion_id, tipo, referencia)` garantiza un solo
 * aviso por postulación y hecho; `referencia` no tiene FK porque apunta a una tabla distinta según
 * el tipo. Sin contenido del correo ni dirección, y sin `updated_at`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('avisos_enviados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('municipalidades')->restrictOnDelete();
            $table->foreignId('postulacion_id')->constrained('postulaciones')->restrictOnDelete();
            $table->string('tipo', 40);
            $table->unsignedBigInteger('referencia');
            $table->char('notificacion_id', 36);
            $table->dateTime('enviado_en', 6)->nullable();
            $table->dateTime('created_at', 6);

            $table->unique(['postulacion_id', 'tipo', 'referencia']);
            $table->index(['tenant_id', 'tipo', 'referencia']);
            // `RegistroDeAvisos::marcarEnviado()` actualiza la fila por el UUID de la notificación.
            $table->index('notificacion_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('avisos_enviados');
    }
};
