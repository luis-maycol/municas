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
