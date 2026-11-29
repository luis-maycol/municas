<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

// Rojo esperado hasta T286: las tablas departamentos y provincias (T285) y la migración de
// datos que las carga desde database/data/ubigeo-provincias.csv (T286) (R-62, R-78).

afterEach(function () {
    // DatabaseMigrations deja la BD sin tablas al terminar: las pruebas con RefreshDatabase
    // que corran después en el mismo proceso deben volver a migrar.
    RefreshDatabaseState::$migrated = false;
});

test('el catálogo tiene 25 departamentos y 196 provincias del INEI, con códigos únicos', function () {
    $departamentos = DB::table('departamentos')->pluck('codigo');
    $provincias = DB::table('provincias')->get(['codigo', 'departamento_codigo']);

    expect($departamentos)->toHaveCount(25)
        ->and($departamentos->unique())->toHaveCount(25)
        ->and($provincias)->toHaveCount(196)
        ->and($provincias->pluck('codigo')->unique())->toHaveCount(196)
        ->and(DB::table('departamentos')->where('codigo', '07')->value('nombre'))->toBe('CALLAO')
        ->and(DB::table('provincias')->where('codigo', '0501')->value('nombre'))->toBe('HUAMANGA');
});

test('cada provincia empieza con el código de su departamento', function () {
    $malUbicadas = DB::table('provincias')->get(['codigo', 'departamento_codigo'])
        ->reject(fn (object $provincia): bool => str_starts_with($provincia->codigo, $provincia->departamento_codigo))
        ->pluck('codigo')
        ->all();

    expect($malUbicadas)->toBe([]);
});

test('volver a correr el upsert de la migración de datos no duplica filas', function () {
    $archivos = glob(database_path('migrations/*_cargar_catalogo_ubigeo.php')) ?: [];

    expect($archivos)->toHaveCount(1);

    /** @var Migration $migracion */
    $migracion = require $archivos[0];
    $migracion->up();
    $migracion->up();

    expect(DB::table('departamentos')->count())->toBe(25)
        ->and(DB::table('provincias')->count())->toBe(196);
});
