<?php

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Rojo esperado hasta T143: migraciones ampliar_planes_con_precios (T142) y
// ampliar_municipalidades_con_plan_contratado (T143). El rollback vuelve hasta antes de la
// primera, también si hay migraciones posteriores (p. ej. solicitudes_demo, T178).

afterEach(function () {
    // DatabaseMigrations deja la BD sin tablas al terminar: las pruebas con RefreshDatabase
    // que corran después en el mismo proceso deben volver a migrar.
    RefreshDatabaseState::$migrated = false;
});

/**
 * Inserta una municipalidad con solo las columnas de la 001 y devuelve su id.
 */
function sembrarMunicipalidadSinPlanContratado(int $planId, string $sufijo): int
{
    return DB::table('municipalidades')->insertGetId([
        'razon_social' => 'Municipalidad Distrital '.$sufijo,
        'ruc' => '2013'.str_pad($sufijo, 7, '0', STR_PAD_LEFT),
        'ubigeo' => '050101',
        'tipo' => 'distrital',
        'slug' => 'muni-'.$sufijo,
        'plan_id' => $planId,
        'created_at' => '2026-10-01 00:00:00',
        'updated_at' => '2026-10-01 00:00:00',
    ]);
}

test('al volver a migrar, los planes y municipalidades existentes quedan rellenados y obligatorios', function () {
    $pasos = DB::table('migrations')->where('migration', '>=', '2026_10_31_195918_ampliar_planes_con_precios')->count();
    Artisan::call('migrate:rollback', ['--step' => $pasos]);

    expect(Schema::hasColumn('planes', 'precio_anual_centimos'))->toBeFalse()
        ->and(Schema::hasColumn('municipalidades', 'periodo'))->toBeFalse();

    $planes = [];
    foreach (['Básico' => [2, 5, 1024], 'Estándar' => [5, 15, 5120], 'Provincial' => [15, 50, 20480], 'Plan Antiguo' => [1, 2, 512]] as $nombre => [$convocatorias, $usuarios, $almacenamiento]) {
        $planes[$nombre] = DB::table('planes')->insertGetId([
            'nombre' => $nombre,
            'max_convocatorias_activas' => $convocatorias,
            'max_usuarios' => $usuarios,
            'max_almacenamiento_mb' => $almacenamiento,
            'created_at' => '2026-10-01 00:00:00',
            'updated_at' => '2026-10-01 00:00:00',
        ]);
    }

    $municipalidades = [];
    foreach (array_keys($planes) as $indice => $nombre) {
        $municipalidades[$nombre] = sembrarMunicipalidadSinPlanContratado($planes[$nombre], (string) ($indice + 1));
    }

    Artisan::call('migrate');

    $esperados = [
        'Básico' => ['descripcion' => 'Distritales con pocas convocatorias al año.', 'precio_mensual_centimos' => 29000, 'precio_trimestral_centimos' => 83000, 'precio_anual_centimos' => 290000, 'visible' => 1, 'recomendado' => 0, 'orden' => 1],
        'Estándar' => ['descripcion' => 'Distritales con varias áreas que convocan.', 'precio_mensual_centimos' => 59000, 'precio_trimestral_centimos' => 168000, 'precio_anual_centimos' => 590000, 'visible' => 1, 'recomendado' => 1, 'orden' => 2],
        'Provincial' => ['descripcion' => 'Provinciales y distritales grandes.', 'precio_mensual_centimos' => 119000, 'precio_trimestral_centimos' => 339000, 'precio_anual_centimos' => 1190000, 'visible' => 1, 'recomendado' => 0, 'orden' => 3],
        'Plan Antiguo' => ['descripcion' => 'Plan por revisar', 'precio_mensual_centimos' => 29000, 'precio_trimestral_centimos' => 83000, 'precio_anual_centimos' => 290000, 'visible' => 0, 'recomendado' => 0, 'orden' => 99],
    ];

    foreach ($esperados as $nombre => $valores) {
        $plan = (array) DB::table('planes')->where('id', $planes[$nombre])->first(array_keys($valores));

        expect(array_map('intval', array_diff_key($plan, ['descripcion' => true])))
            ->toBe(array_diff_key($valores, ['descripcion' => true]), "Plan {$nombre}")
            ->and($plan['descripcion'])->toBe($valores['descripcion'], "Descripción de {$nombre}");

        $municipalidad = DB::table('municipalidades')->where('id', $municipalidades[$nombre])->first(['periodo', 'precio_pactado_centimos']);

        expect($municipalidad?->periodo)->toBe('anual', "Periodo de la municipalidad con {$nombre}")
            ->and((int) $municipalidad?->precio_pactado_centimos)->toBe($valores['precio_anual_centimos'], "Precio pactado con {$nombre}");
    }

    $nulables = fn (string $tabla, array $columnas): array => collect(Schema::getColumns($tabla))
        ->whereIn('name', $columnas)
        ->mapWithKeys(fn (array $columna): array => [$columna['name'] => $columna['nullable']])
        ->sortKeys()
        ->all();

    expect($nulables('planes', ['descripcion', 'precio_mensual_centimos', 'precio_trimestral_centimos', 'precio_anual_centimos', 'visible', 'recomendado', 'orden', 'version']))
        ->toBe([
            'descripcion' => false,
            'orden' => false,
            'precio_anual_centimos' => false,
            'precio_mensual_centimos' => false,
            'precio_trimestral_centimos' => false,
            'recomendado' => false,
            'version' => false,
            'visible' => false,
        ])
        ->and($nulables('municipalidades', ['periodo', 'precio_pactado_centimos']))
        ->toBe(['periodo' => false, 'precio_pactado_centimos' => false]);
});
