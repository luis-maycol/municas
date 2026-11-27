<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provincias del catálogo del INEI (R-62, data-model.md §provincias): datos de plataforma, sin
 * `tenant_id`. El código de 4 dígitos empieza con el de su departamento.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('provincias', function (Blueprint $table) {
            $table->char('codigo', 4)->primary();
            $table->char('departamento_codigo', 2);
            $table->string('nombre', 80);

            $table->foreign('departamento_codigo')->references('codigo')->on('departamentos')->restrictOnDelete();
            $table->unique(['departamento_codigo', 'nombre']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('provincias');
    }
};
