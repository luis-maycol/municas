<?php

use App\Models\Municipalidad;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Rojo esperado hasta T287: la columna generada municipalidades.provincia_codigo (FR-030,
// R-62, R-78). El rollback vuelve hasta antes de esa migración, también si hay posteriores.

afterEach(function () {
    // DatabaseMigrations deja la BD sin tablas al terminar: las pruebas con RefreshDatabase
    // que corran después en el mismo proceso deben volver a migrar.
    RefreshDatabaseState::$migrated = false;
});

test('provincia_codigo se calcula para las municipalidades registradas antes de la migración', function () {
    $archivos = glob(database_path('migrations/*_agregar_provincia_codigo_a_municipalidades.php')) ?: [];

    expect($archivos)->toHaveCount(1);

    $migracion = basename($archivos[0], '.php');
    $pasos = DB::table('migrations')->where('migration', '>=', $migracion)->count();
    Artisan::call('migrate:rollback', ['--step' => $pasos]);

    expect(Schema::hasColumn('municipalidades', 'provincia_codigo'))->toBeFalse();

    // Una con provincia del catálogo y otra con un ubigeo anterior que no está en él.
    $huamanga = Municipalidad::factory()->create(['ubigeo' => '050101']);
    $fueraDelCatalogo = Municipalidad::factory()->create(['ubigeo' => '999901']);

    Artisan::call('migrate');

    expect(DB::table('municipalidades')->where('id', $huamanga->id)->value('provincia_codigo'))->toBe('0501')
        ->and(DB::table('municipalidades')->where('id', $fueraDelCatalogo->id)->value('provincia_codigo'))->toBe('9999')
        ->and(collect(Schema::getIndexes('municipalidades'))->contains(
            fn (array $indice): bool => $indice['columns'] === ['provincia_codigo'],
        ))->toBeTrue()
        ->and(collect(Schema::getForeignKeys('municipalidades'))->contains(
            fn (array $llave): bool => $llave['columns'] === ['provincia_codigo'],
        ))->toBeFalse();
});

test('la provincia de la municipalidad sale del catálogo por provincia_codigo', function () {
    $municipalidad = Municipalidad::factory()->create(['ubigeo' => '050101'])->refresh();

    expect($municipalidad->provincia_codigo)->toBe('0501')
        ->and($municipalidad->provincia?->nombre)->toBe('HUAMANGA')
        ->and($municipalidad->provincia?->departamento->nombre)->toBe('AYACUCHO');
});
