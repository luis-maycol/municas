<?php

use App\Models\Auditoria;
use App\Models\Plan;

// Rojo esperado hasta T157: la auditoría de los campos nuevos llega con GuardarPlan (T155).

function auditoriaDePlan(string $accion): Auditoria
{
    return consultarSinAislamiento(fn (): Auditoria => Auditoria::query()->where('accion', $accion)->sole());
}

test('plan.creado guarda todos los campos editables, con los precios en céntimos', function () {
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->post(route('admin.planes.store'), [
            'nombre' => 'Plan Regional',
            'descripcion' => 'Municipalidades con muchas áreas.',
            'max_convocatorias_activas' => '10',
            'max_usuarios' => '30',
            'max_almacenamiento_mb' => '10240',
            'precio_mensual' => '590',
            'precio_trimestral' => '1680,50',
            'precio_anual' => '5900',
            'visible' => '1',
            'recomendado' => '1',
            'orden' => '4',
        ])
        ->assertSessionHasNoErrors();

    $plan = Plan::query()->where('nombre', 'Plan Regional')->sole();
    $auditoria = auditoriaDePlan('plan.creado');

    expect($auditoria->tenant_id)->toBeNull()
        ->and($auditoria->actor_id)->toBe($superAdmin->id)
        ->and($auditoria->sujeto_tipo)->toBe($plan->getMorphClass())
        ->and($auditoria->sujeto_id)->toBe($plan->id)
        ->and(conClavesOrdenadas($auditoria->detalle))->toBe(conClavesOrdenadas([
            'nombre' => 'Plan Regional',
            'descripcion' => 'Municipalidades con muchas áreas.',
            'max_convocatorias_activas' => 10,
            'max_usuarios' => 30,
            'max_almacenamiento_mb' => 10240,
            'precio_mensual_centimos' => 59000,
            'precio_trimestral_centimos' => 168050,
            'precio_anual_centimos' => 590000,
            'visible' => true,
            'recomendado' => true,
            'orden' => 4,
        ]));
});

test('plan.actualizado guarda solo los campos modificados y nunca version ni recomendado_unico', function () {
    $superAdmin = superAdminConDobleFactor();
    $plan = Plan::factory()->conPrecios(59000, 168000, 590000)->create([
        'nombre' => 'Estándar',
        'descripcion' => 'Distritales con varias áreas que convocan.',
        'orden' => 2,
    ]);

    $this->actingAs($superAdmin)
        ->patch(route('admin.planes.update', $plan), [
            'nombre' => 'Estándar',
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => $plan->max_usuarios,
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            ...camposNuevosDePlan($plan),
            'descripcion' => 'Distritales medianos.',
            'precio_anual' => '6000.50',
            'orden' => '5',
            'recomendado' => '1',
        ])
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->version)->toBe(2);

    $auditoria = auditoriaDePlan('plan.actualizado');

    expect($auditoria->tenant_id)->toBeNull()
        ->and($auditoria->actor_id)->toBe($superAdmin->id)
        ->and($auditoria->sujeto_tipo)->toBe($plan->getMorphClass())
        ->and($auditoria->sujeto_id)->toBe($plan->id)
        ->and(conClavesOrdenadas($auditoria->detalle))->toBe(conClavesOrdenadas([
            'antes' => [
                'descripcion' => 'Distritales con varias áreas que convocan.',
                'precio_anual_centimos' => 590000,
                'recomendado' => false,
                'orden' => 2,
            ],
            'despues' => [
                'descripcion' => 'Distritales medianos.',
                'precio_anual_centimos' => 600050,
                'recomendado' => true,
                'orden' => 5,
            ],
        ]));
});

test('un campo sin cambio no aparece en antes ni en despues', function () {
    $plan = Plan::factory()->conPrecios(29000, 83000, 290000)->create(['max_usuarios' => 5]);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.planes.update', $plan), [
            'nombre' => $plan->nombre,
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => '8',
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            ...camposNuevosDePlan($plan),
        ])
        ->assertSessionHasNoErrors();

    $detalle = auditoriaDePlan('plan.actualizado')->detalle;

    expect(conClavesOrdenadas($detalle['antes']))->toBe(['max_usuarios' => 5])
        ->and($detalle['despues'])->toBe(['max_usuarios' => 8])
        ->and($detalle['antes'])->not->toHaveKeys(['nombre', 'precio_mensual_centimos', 'version', 'recomendado_unico'])
        ->and($detalle['despues'])->not->toHaveKeys(['nombre', 'precio_mensual_centimos', 'version', 'recomendado_unico']);
});
