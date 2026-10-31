<?php

use App\Models\Municipalidad;
use App\Models\Plan;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T157: precios, descripción y versión llegan con T154–T157.

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function formularioDePlanNuevo(array $cambios = []): array
{
    return [
        'nombre' => 'Plan Regional',
        'descripcion' => 'Municipalidades con muchas áreas.',
        'max_convocatorias_activas' => 10,
        'max_usuarios' => 30,
        'max_almacenamiento_mb' => 10240,
        'precio_mensual' => '590',
        'precio_trimestral' => '1680',
        'precio_anual' => '5900',
        'visible' => '1',
        'recomendado' => '0',
        'orden' => 4,
        ...$cambios,
    ];
}

test('crear un plan guarda los precios en céntimos aunque se escriban con coma o con punto', function (string $escrito, int $centimos) {
    $this->actingAs(superAdminConDobleFactor())
        ->post(route('admin.planes.store'), formularioDePlanNuevo(['precio_trimestral' => $escrito]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.planes.index'));

    $plan = Plan::query()->where('nombre', 'Plan Regional')->sole();

    expect($plan->precio_trimestral_centimos)->toBe($centimos)
        ->and($plan->precio_mensual_centimos)->toBe(59000)
        ->and($plan->precio_anual_centimos)->toBe(590000)
        ->and($plan->descripcion)->toBe('Municipalidades con muchas áreas.')
        ->and($plan->visible)->toBeTrue()
        ->and($plan->recomendado)->toBeFalse()
        ->and($plan->orden)->toBe(4)
        ->and($plan->version)->toBe(1);
})->with([
    'entero' => ['1680', 168000],
    'coma con un decimal' => ['1680,5', 168050],
    'punto con dos decimales' => ['1680.50', 168050],
    'con espacios' => [' 1680,50 ', 168050],
]);

test('editar un plan guarda los precios en céntimos y sube la versión', function (string $escrito, int $centimos) {
    $plan = Plan::factory()->conPrecios(59000, 168000, 590000)->create();

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.planes.update', $plan), [
            'nombre' => $plan->nombre,
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => $plan->max_usuarios,
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            ...camposNuevosDePlan($plan),
            'precio_anual' => $escrito,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.planes.index'));

    $plan->refresh();

    expect($plan->precio_anual_centimos)->toBe($centimos)
        ->and($plan->precio_mensual_centimos)->toBe(59000)
        ->and($plan->version)->toBe(2);
})->with([
    'entero' => ['1680', 168000],
    'coma con un decimal' => ['1680,5', 168050],
    'punto con dos decimales' => ['1680.50', 168050],
]);

test('la lista va por orden con precios en céntimos, visibilidad, recomendado y municipalidades que lo usan', function () {
    $provincial = Plan::factory()->conPrecios(119000, 339000, 1190000)->create(['nombre' => 'Provincial', 'orden' => 3]);
    $basico = Plan::factory()->conPrecios(29000, 83000, 290000)->oculto()->create(['nombre' => 'Básico', 'orden' => 1]);
    $estandar = Plan::factory()->conPrecios(59000, 168000, 590000)->recomendado()->create(['nombre' => 'Estándar', 'orden' => 2]);
    Municipalidad::factory()->count(2)->for($estandar)->create();

    $this->actingAs(superAdminConDobleFactor())
        ->get(route('admin.planes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('admin/planes/index')
            ->has('planes', 3)
            ->where('planes.0.id', $basico->id)
            ->where('planes.0.visible', false)
            ->where('planes.0.recomendado', false)
            ->where('planes.0.precio_mensual_centimos', 29000)
            ->where('planes.0.municipalidades', 0)
            ->where('planes.1.id', $estandar->id)
            ->where('planes.1.recomendado', true)
            ->where('planes.1.precio_trimestral_centimos', 168000)
            ->where('planes.1.municipalidades', 2)
            ->where('planes.2.id', $provincial->id)
            ->where('planes.2.precio_anual_centimos', 1190000)
            ->where('planes.2.descripcion', $provincial->descripcion)
            ->where('planes.2.version', 1));
});

test('un dato inválido da error en su campo con el motivo y no crea el plan', function (array $cambios, string $campo, ?string $motivo) {
    $respuesta = $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.planes.create'))
        ->post(route('admin.planes.store'), formularioDePlanNuevo($cambios))
        ->assertSessionHasErrors($campo);

    if ($motivo !== null) {
        expect(session('errors')->first($campo))->toContain($motivo);
    }

    expect(Plan::query()->where('nombre', 'Plan Regional')->exists())->toBeFalse();
})->with([
    'precio negativo' => [['precio_mensual' => '-5'], 'precio_mensual', null],
    'precio cero' => [['precio_trimestral' => '0'], 'precio_trimestral', 'mayor que cero'],
    'precio con tres decimales' => [['precio_anual' => '10.555'], 'precio_anual', 'dos decimales'],
    'precio vacío' => [['precio_mensual' => ''], 'precio_mensual', null],
    'precio con texto' => [['precio_anual' => 'abc'], 'precio_anual', null],
    'descripción vacía' => [['descripcion' => ''], 'descripcion', null],
    'descripción de 121 caracteres' => [['descripcion' => str_repeat('a', 121)], 'descripcion', null],
]);

test('un nombre repetido da su mensaje y no crea otro plan', function () {
    Plan::factory()->create(['nombre' => 'Plan Regional']);

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.planes.create'))
        ->post(route('admin.planes.store'), formularioDePlanNuevo())
        ->assertSessionHasErrors(['nombre' => 'Ya existe un plan con ese nombre.']);

    expect(Plan::query()->where('nombre', 'Plan Regional')->count())->toBe(1);
});

test('un precio inválido al editar no cambia el plan', function () {
    $plan = Plan::factory()->conPrecios(59000, 168000, 590000)->create();

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.planes.edit', $plan))
        ->patch(route('admin.planes.update', $plan), [
            'nombre' => $plan->nombre,
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => $plan->max_usuarios,
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            ...camposNuevosDePlan($plan),
            'precio_mensual' => '10.555',
        ])
        ->assertSessionHasErrors('precio_mensual');

    $plan->refresh();

    expect($plan->precio_mensual_centimos)->toBe(59000)
        ->and($plan->version)->toBe(1);
});

test('ocultar un plan asignado no cambia el plan de ninguna municipalidad', function () {
    $plan = Plan::factory()->create();
    $municipalidades = Municipalidad::factory()->count(2)->for($plan)->create();

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.planes.update', $plan), [
            'nombre' => $plan->nombre,
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => $plan->max_usuarios,
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            ...camposNuevosDePlan($plan),
            'visible' => '0',
        ])
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->visible)->toBeFalse();

    foreach ($municipalidades as $municipalidad) {
        expect($municipalidad->refresh()->plan_id)->toBe($plan->id);
    }
});

test('sin orden, el plan nuevo va al final y al editar conserva el suyo', function () {
    Plan::factory()->create(['orden' => 7]);
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->post(route('admin.planes.store'), formularioDePlanNuevo(['orden' => '']))
        ->assertSessionHasNoErrors();

    $plan = Plan::query()->where('nombre', 'Plan Regional')->sole();

    expect($plan->orden)->toBe(8);

    $this->actingAs($superAdmin)
        ->patch(route('admin.planes.update', $plan), [
            'nombre' => $plan->nombre,
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => $plan->max_usuarios,
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            ...camposNuevosDePlan($plan),
            'orden' => '',
        ])
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->orden)->toBe(8);
});
