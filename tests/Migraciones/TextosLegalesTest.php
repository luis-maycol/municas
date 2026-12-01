<?php

use App\Enums\ClaveTextoLegal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

// Rojo esperado hasta T383: la tabla textos_legales (T381) y la migración de datos que la carga
// desde database/data/textos-legales (T383) (R-89).

afterEach(function () {
    // DatabaseMigrations deja la BD sin tablas al terminar: las pruebas con RefreshDatabase
    // que corran después en el mismo proceso deben volver a migrar.
    RefreshDatabaseState::$migrated = false;
});

test('hay un texto por cada clave en la versión 2026-12, con su título y el SHA-256 de su contenido', function () {
    $textos = DB::table('textos_legales')->where('version', '2026-12')->get()->keyBy('clave');

    expect($textos->keys()->sort()->values()->all())->toBe(collect(ClaveTextoLegal::cases())->map->value->sort()->values()->all());

    foreach ($textos as $texto) {
        expect($texto->sha256)->toBe(hash('sha256', $texto->contenido))
            ->and($texto->titulo)->not->toBe('')
            ->and($texto->contenido)->not->toStartWith('titulo:')
            ->and($texto->vigente_desde)->not->toBeNull();
    }

    expect($textos['consentimiento_datos']->contenido)->toContain('{municipalidad}');
});

test('volver a correr la migración de datos no duplica filas', function () {
    $archivos = glob(database_path('migrations/*_cargar_textos_legales.php')) ?: [];

    expect($archivos)->toHaveCount(1);

    /** @var Migration $migracion */
    $migracion = require $archivos[0];
    $migracion->up();
    $migracion->up();

    expect(DB::table('textos_legales')->count())->toBe(count(ClaveTextoLegal::cases()));
});
