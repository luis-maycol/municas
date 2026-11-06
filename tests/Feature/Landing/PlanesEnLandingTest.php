<?php

use App\Models\Plan;
use App\Services\CatalogoDePlanes;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T170: LandingController (T166) y la página `landing` (T170).

/**
 * Los tres planes de la carga inicial (FR-006), creados fuera de orden.
 */
function crearPlanesDeLaLanding(): void
{
    Plan::factory()->conPrecios(119000, 339000, 1190000)->create(['nombre' => 'Provincial', 'orden' => 3]);
    Plan::factory()->conPrecios(29000, 83000, 290000)->create(['nombre' => 'Básico', 'orden' => 1]);
    Plan::factory()->conPrecios(59000, 168000, 590000)->recomendado()->create(['nombre' => 'Estándar', 'orden' => 2]);
}

/**
 * @return array<string, mixed>
 */
function propsDeLaLanding(): array
{
    return test()->get(route('home'))->assertOk()->viewData('page')['props'];
}

test('la landing solo lista los planes visibles, en orden, con la forma exacta del catálogo', function () {
    crearPlanesDeLaLanding();
    Plan::factory()->oculto()->create(['nombre' => 'Plan Antiguo', 'orden' => 0]);

    $planes = propsDeLaLanding()['planes'];

    expect(array_column($planes, 'nombre'))->toBe(['Básico', 'Estándar', 'Provincial'])
        ->and($planes)->toBe(app(CatalogoDePlanes::class)->visibles());

    foreach ($planes as $plan) {
        expect($plan)->not->toHaveKeys(['version', 'visible', 'orden', 'recomendado_unico']);
    }
});

test('el ahorro de los datos iniciales es 16 % anual, 4 % trimestral del Básico y 5 % del resto', function () {
    crearPlanesDeLaLanding();

    $ahorros = collect(propsDeLaLanding()['planes'])->mapWithKeys(fn (array $plan): array => [$plan['nombre'] => [
        $plan['precios']['mensual']['ahorro_porcentaje'],
        $plan['precios']['trimestral']['ahorro_porcentaje'],
        $plan['precios']['anual']['ahorro_porcentaje'],
    ]])->all();

    expect($ahorros)->toBe([
        'Básico' => [null, 4, 16],
        'Estándar' => [null, 5, 16],
        'Provincial' => [null, 5, 16],
    ]);
});

test('sin planes visibles la lista llega vacía', function () {
    Plan::factory()->oculto()->count(2)->create();

    expect(propsDeLaLanding()['planes'])->toBe([]);
});

test('la marca de precios referenciales sigue a la configuración', function (bool $referenciales) {
    config()->set('municas.precios_referenciales', $referenciales);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('landing')
            ->where('precios_referenciales', $referenciales)
        );
})->with([
    'activa' => true,
    'desactivada' => false,
]);

test('un precio cambiado se ve en la siguiente petición, sin caché', function () {
    $plan = Plan::factory()->conPrecios(29000, 83000, 290000)->create(['nombre' => 'Básico']);

    expect(propsDeLaLanding()['planes'][0]['precios']['anual']['centimos'])->toBe(290000);

    $plan->update(['precio_anual_centimos' => 310000]);

    expect(propsDeLaLanding()['planes'][0]['precios']['anual']['centimos'])->toBe(310000);
});
