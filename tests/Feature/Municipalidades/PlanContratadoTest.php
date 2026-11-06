<?php

use App\Enums\PeriodoContratado;
use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

// Rojo esperado hasta T160: periodo obligatorio y AsignarPlan en la edición llegan con T160.

beforeEach(function () {
    Notification::fake();
});

/**
 * @return Collection<int, Auditoria>
 */
function auditoriasDePlanCambiado(): Collection
{
    return consultarSinAislamiento(fn (): Collection => Auditoria::query()->where('accion', 'municipalidad.plan_cambiado')->orderBy('id')->get());
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function edicionDeMunicipalidad(Municipalidad $municipalidad, array $cambios = []): array
{
    return [
        'razon_social' => $municipalidad->razon_social,
        'ruc' => $municipalidad->ruc,
        'ubigeo' => $municipalidad->ubigeo,
        'tipo' => $municipalidad->tipo->value,
        'plan_id' => $municipalidad->plan_id,
        'periodo' => $municipalidad->periodo->value,
        ...$cambios,
    ];
}

test('el alta exige el periodo', function (array $cambios) {
    $datos = datosDeAltaDeMunicipalidad($cambios);
    unset($datos['periodo']);

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.municipalidades.create'))
        ->post(route('admin.municipalidades.store'), [...$datos, ...$cambios])
        ->assertSessionHasErrors('periodo');

    expect(Municipalidad::query()->where('slug', 'huamanga')->exists())->toBeFalse();
})->with([
    'sin periodo' => [[]],
    'periodo inválido' => [['periodo' => 'semestral']],
]);

test('el alta copia el precio vigente del periodo y lo audita con origen alta', function () {
    $plan = Plan::factory()->conPrecios(59000, 168000, 590000)->create();

    $this->actingAs(superAdminConDobleFactor())
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad(['plan_id' => $plan->id, 'periodo' => 'trimestral']))
        ->assertSessionHasNoErrors();

    $municipalidad = Municipalidad::query()->where('slug', 'huamanga')->sole();

    expect($municipalidad->plan_id)->toBe($plan->id)
        ->and($municipalidad->periodo)->toBe(PeriodoContratado::Trimestral)
        ->and($municipalidad->precio_pactado_centimos)->toBe(168000);

    $auditoria = auditoriasDePlanCambiado()->sole();

    expect($auditoria->tenant_id)->toBe($municipalidad->id)
        ->and(conClavesOrdenadas($auditoria->detalle))->toBe(conClavesOrdenadas([
            'origen' => 'alta',
            'antes' => null,
            'despues' => ['plan_id' => $plan->id, 'periodo' => 'trimestral', 'precio_pactado_centimos' => 168000],
        ]));
});

test('cambiar después el precio de lista no cambia el precio pactado', function () {
    $superAdmin = superAdminConDobleFactor();
    $plan = Plan::factory()->conPrecios(59000, 168000, 590000)->create();

    $this->actingAs($superAdmin)
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad(['plan_id' => $plan->id, 'periodo' => 'anual']))
        ->assertSessionHasNoErrors();

    $this->actingAs($superAdmin)
        ->patch(route('admin.planes.update', $plan), [
            'nombre' => $plan->nombre,
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => $plan->max_usuarios,
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            ...camposNuevosDePlan($plan),
            'precio_anual' => '6500',
        ])
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->precio_anual_centimos)->toBe(650000)
        ->and(Municipalidad::query()->where('slug', 'huamanga')->sole()->precio_pactado_centimos)->toBe(590000);
});

test('editar con otro plan o periodo fija el precio vigente y audita el cambio con origen edicion', function (string $cambio) {
    $anterior = Plan::factory()->conPrecios(29000, 83000, 290000)->create();
    $nuevo = Plan::factory()->conPrecios(119000, 339000, 1190000)->create();
    $municipalidad = Municipalidad::factory()->for($anterior)->create();
    $cambios = $cambio === 'plan' ? ['plan_id' => $nuevo->id] : ['periodo' => 'mensual'];

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.municipalidades.update', $municipalidad), edicionDeMunicipalidad($municipalidad, $cambios))
        ->assertSessionHasNoErrors();

    $municipalidad->refresh();
    $esperado = $cambio === 'plan'
        ? ['plan_id' => $nuevo->id, 'periodo' => 'anual', 'precio_pactado_centimos' => 1190000]
        : ['plan_id' => $anterior->id, 'periodo' => 'mensual', 'precio_pactado_centimos' => 29000];

    expect([
        'plan_id' => $municipalidad->plan_id,
        'periodo' => $municipalidad->periodo->value,
        'precio_pactado_centimos' => $municipalidad->precio_pactado_centimos,
    ])->toBe($esperado);

    $auditoria = auditoriasDePlanCambiado()->sole();

    expect($auditoria->tenant_id)->toBe($municipalidad->id)
        ->and(conClavesOrdenadas($auditoria->detalle))->toBe(conClavesOrdenadas([
            'origen' => 'edicion',
            'antes' => ['plan_id' => $anterior->id, 'periodo' => 'anual', 'precio_pactado_centimos' => 290000],
            'despues' => $esperado,
        ]));
})->with(['plan', 'periodo']);

test('editar sin cambiar plan ni periodo no audita un cambio de plan ni toca el precio pactado', function () {
    $plan = Plan::factory()->conPrecios(29000, 83000, 290000)->create();
    $municipalidad = Municipalidad::factory()->for($plan)->create();
    $plan->update(['precio_anual_centimos' => 300000]);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.municipalidades.update', $municipalidad), edicionDeMunicipalidad($municipalidad, ['razon_social' => 'Municipalidad Distrital de Prueba']))
        ->assertSessionHasNoErrors();

    $municipalidad->refresh();

    expect($municipalidad->razon_social)->toBe('Municipalidad Distrital de Prueba')
        ->and($municipalidad->precio_pactado_centimos)->toBe(290000)
        ->and(auditoriasDePlanCambiado())->toHaveCount(0);
});

test('la edición exige el periodo', function () {
    $municipalidad = Municipalidad::factory()->create();
    $datos = edicionDeMunicipalidad($municipalidad);
    unset($datos['periodo']);

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.municipalidades.edit', $municipalidad))
        ->patch(route('admin.municipalidades.update', $municipalidad), $datos)
        ->assertSessionHasErrors('periodo');
});

test('el Súper Admin puede asignar un plan oculto', function () {
    $superAdmin = superAdminConDobleFactor();
    $oculto = Plan::factory()->oculto()->conPrecios(10000, 28000, 100000)->create();
    $otroOculto = Plan::factory()->oculto()->conPrecios(20000, 56000, 200000)->create();

    $this->actingAs($superAdmin)
        ->post(route('admin.municipalidades.store'), datosDeAltaDeMunicipalidad(['plan_id' => $oculto->id, 'periodo' => 'mensual']))
        ->assertSessionHasNoErrors();

    $municipalidad = Municipalidad::query()->where('slug', 'huamanga')->sole();

    expect($municipalidad->plan_id)->toBe($oculto->id)
        ->and($municipalidad->precio_pactado_centimos)->toBe(10000);

    $this->actingAs($superAdmin)
        ->patch(route('admin.municipalidades.update', $municipalidad), edicionDeMunicipalidad($municipalidad, ['plan_id' => $otroOculto->id]))
        ->assertSessionHasNoErrors();

    expect($municipalidad->refresh()->plan_id)->toBe($otroOculto->id)
        ->and($municipalidad->precio_pactado_centimos)->toBe(20000);
});
