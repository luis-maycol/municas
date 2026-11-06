<?php

use App\Models\Plan;

// Rojo esperado hasta T157: el bloqueo optimista por `version` llega con GuardarPlan (T155).

test('el segundo en guardar con la misma versión recibe el aviso y no pisa el cambio del primero', function () {
    $plan = Plan::factory()->conPrecios(59000, 168000, 590000)->create();
    $formulario = [
        'nombre' => $plan->nombre,
        'max_convocatorias_activas' => $plan->max_convocatorias_activas,
        'max_usuarios' => $plan->max_usuarios,
        'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
        ...camposNuevosDePlan($plan),
    ];
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->patch(route('admin.planes.update', $plan), [...$formulario, 'precio_anual' => '6000'])
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->version)->toBe(2);

    $this->actingAs($superAdmin)
        ->from(route('admin.planes.edit', $plan))
        ->patch(route('admin.planes.update', $plan), [...$formulario, 'precio_anual' => '6500'])
        ->assertSessionHasErrors([
            'version' => 'Otra persona cambió este plan mientras lo editabas. Recarga la página para ver los valores actuales.',
        ]);

    $plan->refresh();

    expect($plan->precio_anual_centimos)->toBe(600000)
        ->and($plan->version)->toBe(2);
});

test('la edición exige la versión leída', function () {
    $plan = Plan::factory()->create();
    $formulario = [
        'nombre' => $plan->nombre,
        'max_convocatorias_activas' => $plan->max_convocatorias_activas,
        'max_usuarios' => $plan->max_usuarios,
        'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
        ...camposNuevosDePlan($plan),
    ];
    unset($formulario['version']);

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.planes.edit', $plan))
        ->patch(route('admin.planes.update', $plan), $formulario)
        ->assertSessionHasErrors('version');

    expect($plan->refresh()->version)->toBe(1);
});

/**
 * Lo que envía el formulario de edición a partir de las props de la página `edit`: todos los
 * campos, con la `version` que leyó esa pestaña.
 *
 * @param  array<string, mixed>  $props
 * @return array<string, mixed>
 */
function formularioDesdeLaPagina(array $props, string $precioMensual): array
{
    return [
        'version' => $props['version'],
        'nombre' => $props['nombre'],
        'descripcion' => $props['descripcion'],
        'precio_mensual' => $precioMensual,
        'precio_trimestral' => solesDe($props['precio_trimestral_centimos']),
        'precio_anual' => solesDe($props['precio_anual_centimos']),
        'max_convocatorias_activas' => $props['max_convocatorias_activas'],
        'max_usuarios' => $props['max_usuarios'],
        'max_almacenamiento_mb' => $props['max_almacenamiento_mb'],
        'orden' => $props['orden'],
        'visible' => $props['visible'] ? '1' : '0',
        'recomendado' => $props['recomendado'] ? '1' : '0',
    ];
}

test('dos pestañas abiertas: la segunda en guardar recibe el aviso y la BD conserva el cambio de la primera', function () {
    $plan = Plan::factory()->conPrecios(119000, 339000, 1190000)->create(['nombre' => 'Provincial']);
    $superAdmin = superAdminConDobleFactor();
    $leerPagina = function () use ($superAdmin, $plan): array {
        /** @var array<string, mixed> $props */
        $props = $this->actingAs($superAdmin)->get(route('admin.planes.edit', $plan))
            ->assertOk()
            ->inertiaProps('plan');

        return $props;
    };

    $pestanaA = $leerPagina();
    $pestanaB = $leerPagina();

    $this->actingAs($superAdmin)
        ->from(route('admin.planes.edit', $plan))
        ->patch(route('admin.planes.update', $plan), formularioDesdeLaPagina($pestanaA, '1200'))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.planes.index'));

    $this->actingAs($superAdmin)
        ->from(route('admin.planes.edit', $plan))
        ->patch(route('admin.planes.update', $plan), formularioDesdeLaPagina($pestanaB, '1250'))
        ->assertRedirect(route('admin.planes.edit', $plan))
        ->assertSessionHasErrors([
            'version' => 'Otra persona cambió este plan mientras lo editabas. Recarga la página para ver los valores actuales.',
        ]);

    $plan->refresh();

    expect($plan->precio_mensual_centimos)->toBe(120000)
        ->and($plan->version)->toBe(2);
});
