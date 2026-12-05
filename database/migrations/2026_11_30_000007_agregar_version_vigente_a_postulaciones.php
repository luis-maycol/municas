<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clave foránea de la versión vigente de cada postulación (R-85, data-model.md
 * §postulaciones). Va aparte porque `versiones_postulacion` se crea después de `postulaciones`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->foreign('version_vigente_id')->references('id')->on('versiones_postulacion')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->dropForeign(['version_vigente_id']);
        });
    }
};
