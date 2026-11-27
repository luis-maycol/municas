<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provincia de cada municipalidad para el filtro del portal (FR-030, R-62): columna generada a
 * partir del ubigeo, con índice y sin clave foránea, para que una municipalidad ya registrada
 * con un ubigeo fuera del catálogo no haga fallar la migración. La regla ProvinciaDeUbigeo lo
 * exige al registrar o editar. Compatible con la versión anterior, que no la lee (R-78).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('municipalidades', function (Blueprint $table) {
            $table->char('provincia_codigo', 4)->storedAs('LEFT(ubigeo, 4)')->after('ubigeo');
            $table->index('provincia_codigo');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('municipalidades', function (Blueprint $table) {
            $table->dropIndex(['provincia_codigo']);
            $table->dropColumn('provincia_codigo');
        });
    }
};
