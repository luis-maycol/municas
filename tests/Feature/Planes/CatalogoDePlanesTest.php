<?php

use App\Enums\PeriodoContratado;
use App\Models\Plan;
use App\Services\CatalogoDePlanes;

// Rojo esperado hasta T145: CatalogoDePlanes y los precios de Plan llegan en T142–T145.

/**
 * Crea los tres planes de la carga inicial (FR-006) con sus precios en céntimos.
 */
function crearPlanesIniciales(): void
{
    Plan::factory()->conPrecios(119000, 339000, 1190000)->create(['nombre' => 'Provincial', 'orden' => 3]);
    Plan::factory()->conPrecios(29000, 83000, 290000)->create(['nombre' => 'Básico', 'orden' => 1]);
    Plan::factory()->conPrecios(59000, 168000, 590000)->recomendado()->create(['nombre' => 'Estándar', 'orden' => 2]);
}

test('solo devuelve los planes visibles, por orden y luego por id', function () {
    crearPlanesIniciales();
    Plan::factory()->oculto()->create(['nombre' => 'Plan Antiguo', 'orden' => 0]);
    Plan::factory()->create(['nombre' => 'Empate posterior', 'orden' => 2]);

    $nombres = array_column(app(CatalogoDePlanes::class)->visibles(), 'nombre');

    expect($nombres)->toBe(['Básico', 'Estándar', 'Empate posterior', 'Provincial']);
});

test('cada plan público tiene exactamente las claves de la landing y de «Mi plan»', function () {
    Plan::factory()->conPrecios(29000, 83000, 290000)->create([
        'nombre' => 'Básico',
        'descripcion' => 'Distritales con pocas convocatorias al año.',
        'max_usuarios' => 5,
        'max_convocatorias_activas' => 3,
        'max_almacenamiento_mb' => 1024,
    ]);

    $plan = app(CatalogoDePlanes::class)->visibles()[0];

    expect(array_keys($plan))->toEqualCanonicalizing([
        'id', 'nombre', 'descripcion', 'recomendado', 'max_usuarios',
        'max_convocatorias_activas', 'max_almacenamiento_mb', 'precios',
    ])
        ->and($plan)->not->toHaveKeys(['version', 'visible', 'orden', 'created_at', 'updated_at'])
        ->and(array_keys($plan['precios']))->toBe(['mensual', 'trimestral', 'anual'])
        ->and($plan['precios']['mensual'])->toBe(['centimos' => 29000, 'ahorro_porcentaje' => null])
        ->and($plan['precios']['trimestral'])->toBe(['centimos' => 83000, 'ahorro_porcentaje' => 4])
        ->and($plan['precios']['anual'])->toBe(['centimos' => 290000, 'ahorro_porcentaje' => 16])
        ->and($plan['descripcion'])->toBe('Distritales con pocas convocatorias al año.')
        ->and($plan['recomendado'])->toBeFalse()
        ->and($plan['max_usuarios'])->toBe(5)
        ->and($plan['max_convocatorias_activas'])->toBe(3)
        ->and($plan['max_almacenamiento_mb'])->toBe(1024);
});

test('el ahorro de los precios iniciales se calcula con enteros', function () {
    crearPlanesIniciales();

    $ahorros = collect(app(CatalogoDePlanes::class)->visibles())
        ->mapWithKeys(fn (array $plan): array => [$plan['nombre'] => [
            $plan['precios']['mensual']['ahorro_porcentaje'],
            $plan['precios']['trimestral']['ahorro_porcentaje'],
            $plan['precios']['anual']['ahorro_porcentaje'],
        ]])
        ->all();

    expect($ahorros)->toBe([
        'Básico' => [null, 4, 16],
        'Estándar' => [null, 5, 16],
        'Provincial' => [null, 5, 16],
    ]);
});

test('sin ahorro real el porcentaje es nulo', function (int $trimestral) {
    $plan = Plan::factory()->conPrecios(29000, $trimestral, 290000)->create();

    expect(app(CatalogoDePlanes::class)->ahorro($plan, PeriodoContratado::Trimestral))->toBeNull()
        ->and(app(CatalogoDePlanes::class)->ahorro($plan, PeriodoContratado::Mensual))->toBeNull();
})->with([
    'trimestral igual a tres meses' => [87000],
    'trimestral mayor que tres meses' => [90000],
]);
