<?php

use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\PeriodoContratado;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T200: modelo (T196), ResolverCambioPlan y su request (T198) y CambioPlanController con sus rutas (T200).

beforeEach(fn () => Notification::fake());

/**
 * El RRHH intenta invitar a alguien; devuelve la respuesta de la petición.
 */
function invitarComoRrhh(User $rrhh, Municipalidad $municipalidad, string $email): TestResponse
{
    $respuesta = test()->actingAs($rrhh)->post(route('rrhh.usuarios.store', $municipalidad), [
        'nombre' => 'Persona Nueva',
        'email' => $email,
        'rol' => 'evaluador',
    ]);
    app('auth')->forgetGuards();

    return $respuesta;
}

function invitacionesDe(Municipalidad $municipalidad): int
{
    return consultarSinAislamiento(fn (): int => Invitacion::query()->where('tenant_id', $municipalidad->id)->count());
}

test('aprobar con el precio esperado correcto aplica plan, periodo y precio vigente y deja la solicitud aprobada', function () {
    $superAdmin = superAdminConDobleFactor();
    $basico = planDeCambio('Básico', ['max_usuarios' => 1]);
    $estandar = Plan::factory()->conPrecios(59000, 168000, 590000)->create(['nombre' => 'Estándar', 'max_usuarios' => 5]);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico, PeriodoContratado::Mensual);
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id, 'periodo_solicitado' => PeriodoContratado::Anual]);
    $reloj = app(RelojDeBaseDeDatos::class);

    invitarComoRrhh($rrhh, $municipalidad, 'antes@muni.pe')->assertSessionHasErrors('plan');

    $antes = $reloj->ahora();
    $this->actingAs($superAdmin)
        ->patch(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'aprobar', 'precio_esperado_centimos' => 590000])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    app('auth')->forgetGuards();

    $releida = Municipalidad::query()->findOrFail($municipalidad->id);
    $aprobada = solicitudReleida($pendiente);

    expect($releida->plan_id)->toBe($estandar->id)
        ->and($releida->periodo)->toBe(PeriodoContratado::Anual)
        ->and($releida->precio_pactado_centimos)->toBe(590000)
        ->and($aprobada->estado)->toBe(EstadoSolicitudCambioPlan::Aprobada)
        ->and($aprobada->precio_aplicado_centimos)->toBe(590000)
        ->and($aprobada->resuelta_por)->toBe($superAdmin->id)
        ->and($aprobada->resuelta_en->betweenIncluded($antes, $reloj->ahora()))->toBeTrue()
        ->and($aprobada->observacion)->toBeNull();

    invitarComoRrhh($rrhh, $municipalidad, 'despues@muni.pe')->assertSessionHasNoErrors();

    expect(invitacionesDe($municipalidad))->toBe(1);
});

test('la aprobación usa el precio vigente del plan, no el que tenía al enviarse la solicitud', function () {
    $basico = planDeCambio('Básico');
    $estandar = Plan::factory()->conPrecios(59000, 168000, 590000)->create(['nombre' => 'Estándar']);
    [$municipalidad] = municipalidadEnPlan($basico);
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id, 'periodo_solicitado' => PeriodoContratado::Anual]);
    $estandar->forceFill(['precio_anual_centimos' => 610000])->save();

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'aprobar', 'precio_esperado_centimos' => 610000])
        ->assertSessionHasNoErrors();

    expect(Municipalidad::query()->findOrFail($municipalidad->id)->precio_pactado_centimos)->toBe(610000)
        ->and(solicitudReleida($pendiente)->precio_aplicado_centimos)->toBe(610000);
});

test('un precio esperado distinto del vigente responde 422 sin cambios', function () {
    $basico = planDeCambio('Básico');
    $estandar = Plan::factory()->conPrecios(59000, 168000, 590000)->create(['nombre' => 'Estándar']);
    [$municipalidad] = municipalidadEnPlan($basico, PeriodoContratado::Mensual);
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id, 'periodo_solicitado' => PeriodoContratado::Anual]);

    $this->actingAs(superAdminConDobleFactor())
        ->patchJson(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'aprobar', 'precio_esperado_centimos' => 580000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['precio_esperado_centimos' => 'El precio del plan cambió desde la solicitud. Verificar el nuevo monto antes de aprobar.']);

    $releida = Municipalidad::query()->findOrFail($municipalidad->id);

    expect($releida->plan_id)->toBe($basico->id)
        ->and($releida->precio_pactado_centimos)->toBe(29000)
        ->and(solicitudReleida($pendiente)->estado)->toBe(EstadoSolicitudCambioPlan::Pendiente)
        ->and(auditoriasDeCambioDePlan())->toBe([]);
});

test('bajar a un plan con menos usuarios que los actuales se aprueba, no elimina nada y bloquea la siguiente alta', function () {
    $estandar = planDeCambio('Estándar', ['max_usuarios' => 5]);
    $minimo = planDeCambio('Mínimo', ['max_usuarios' => 1]);
    [$municipalidad, $rrhh] = municipalidadEnPlan($estandar);
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad));
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $minimo->id, 'periodo_solicitado' => PeriodoContratado::Mensual]);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'aprobar', 'precio_esperado_centimos' => 29000])
        ->assertSessionHasNoErrors();
    app('auth')->forgetGuards();

    expect(Municipalidad::query()->findOrFail($municipalidad->id)->plan_id)->toBe($minimo->id)
        ->and(consultarSinAislamiento(fn (): array => User::query()->where('tenant_id', $municipalidad->id)->whereNull('desactivado_en')->pluck('id')->sort()->values()->all()))
        ->toBe(collect([$rrhh->id, $evaluador->id])->sort()->values()->all());

    invitarComoRrhh($rrhh, $municipalidad, 'nuevo@muni.pe')->assertSessionHasErrors('plan');

    expect(invitacionesDe($municipalidad))->toBe(0);
});

test('la aprobación audita municipalidad.plan_cambiado con origen solicitud y los valores antes y después', function () {
    $basico = planDeCambio('Básico');
    $estandar = Plan::factory()->conPrecios(59000, 168000, 590000)->create(['nombre' => 'Estándar']);
    [$municipalidad] = municipalidadEnPlan($basico, PeriodoContratado::Mensual);
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id, 'periodo_solicitado' => PeriodoContratado::Trimestral]);
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->patch(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'aprobar', 'precio_esperado_centimos' => 168000])
        ->assertSessionHasNoErrors();

    $auditoria = collect(auditoriasDeCambioDePlan('municipalidad.plan_cambiado'))->sole();

    expect($auditoria->tenant_id)->toBe($municipalidad->id)
        ->and($auditoria->actor_id)->toBe($superAdmin->id)
        ->and(conClavesOrdenadas($auditoria->detalle))->toBe(conClavesOrdenadas([
            'origen' => 'solicitud',
            'antes' => ['plan_id' => $basico->id, 'periodo' => 'mensual', 'precio_pactado_centimos' => 29000],
            'despues' => ['plan_id' => $estandar->id, 'periodo' => 'trimestral', 'precio_pactado_centimos' => 168000],
        ]));
});
