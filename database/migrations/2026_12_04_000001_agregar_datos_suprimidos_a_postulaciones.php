<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hora en que `municas:suprimir-postulaciones` eliminó el contenido personal de la postulación
 * (FR-040, R-98). Nulo en todas las demás.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->dateTime('datos_suprimidos_en', 6)->nullable()->after('retirada_en');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('postulaciones', function (Blueprint $table) {
            $table->dropColumn('datos_suprimidos_en');
        });
    }
};
