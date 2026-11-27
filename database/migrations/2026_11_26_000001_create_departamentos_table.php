<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Departamentos del catálogo del INEI (R-62, data-model.md §departamentos): datos de
 * plataforma, sin `tenant_id`. Los carga la migración de datos cargar_catalogo_ubigeo.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('departamentos', function (Blueprint $table) {
            $table->char('codigo', 2)->primary();
            $table->string('nombre', 60)->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('departamentos');
    }
};
