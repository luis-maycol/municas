<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Carga de datos del catálogo de departamentos y provincias del INEI (R-62, R-78).
 *
 * Fuente: INEI, dataset «Ubigeos (Códigos de Ubicación Geográfica)» de la Plataforma Nacional
 * de Datos Abiertos, recurso UBIGEOS_2022_1891_distritos.zip (edición UBIGEO 2022, 1 891
 * distritos), consultado el 2026-11-26 y agrupado por provincia en
 * database/data/ubigeo-provincias.csv. Cotejado con jmcastagnetto/ubigeo-peru-aumentado: los
 * códigos coinciden; «NASCA» (1103) se mantiene como lo escribe el INEI.
 *
 * Hace `upsert` por código, así que repetirla no duplica filas. Si el INEI crea una
 * provincia, se actualiza el CSV y se agrega otra migración con el mismo `upsert`; esta no se
 * edita. `down()` no borra nada.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $archivo = fopen(database_path('data/ubigeo-provincias.csv'), 'r');

        if ($archivo === false) {
            throw new RuntimeException('No se pudo abrir database/data/ubigeo-provincias.csv.');
        }

        $cabecera = fgetcsv($archivo, escape: '');

        if ($cabecera !== ['codigo_provincia', 'provincia', 'codigo_departamento', 'departamento']) {
            throw new RuntimeException('La cabecera de database/data/ubigeo-provincias.csv no es la esperada.');
        }

        $departamentos = [];
        $provincias = [];

        while (($fila = fgetcsv($archivo, escape: '')) !== false) {
            if ($fila === [null]) {
                continue;
            }

            [$codigoProvincia, $provincia, $codigoDepartamento, $departamento] = $fila;

            $departamentos[$codigoDepartamento] = ['codigo' => $codigoDepartamento, 'nombre' => $departamento];
            $provincias[] = ['codigo' => $codigoProvincia, 'departamento_codigo' => $codigoDepartamento, 'nombre' => $provincia];
        }

        fclose($archivo);

        DB::transaction(function () use ($departamentos, $provincias): void {
            DB::table('departamentos')->upsert(array_values($departamentos), ['codigo'], ['nombre']);
            DB::table('provincias')->upsert($provincias, ['codigo'], ['departamento_codigo', 'nombre']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
