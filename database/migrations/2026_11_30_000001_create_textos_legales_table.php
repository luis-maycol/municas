<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Textos legales de la plataforma, versionados y sin tenant (FR-019, FR-020, FR-022, R-89,
 * data-model.md §textos_legales). Una versión publicada nunca se edita: un texto nuevo es otra
 * fila. La vigente de cada clave es la de mayor `vigente_desde` que ya empezó según la hora de
 * la BD.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('textos_legales', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 30);
            $table->string('version', 20);
            $table->string('titulo', 150);
            $table->text('contenido');
            $table->char('sha256', 64);
            $table->dateTime('vigente_desde', 6);

            $table->unique(['clave', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('textos_legales');
    }
};
