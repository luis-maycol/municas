<?php

use App\Actions\CambiosDePlan\SolicitarCambioPlan;
use App\Enums\EstadoMunicipalidad;
use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\PeriodoContratado;
use App\Http\Middleware\ModoSoloLectura;
use App\Models\Municipalidad;
use App\Models\SolicitudCambioPlan;
use App\Services\MunicipalidadActual;
use Illuminate\Validation\ValidationException;

// Rojo esperado hasta T200: modelo (T196), acciones (T197, T198) y controladores y rutas de RRHH (T199) y del Súper Admin (T200).

function cantidadDeSolicitudesDeCambio(): int
{
    return consultarSinAislamiento(fn (): int => SolicitudCambioPlan::query()->count());
}

test('suspendida: el POST de solicitud queda bloqueado por solo.lectura y Mi plan se ve en lectura con su pendiente', function () {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'), atributos: ['estado' => EstadoMunicipalidad::Suspendida]);
    $estandar = planDeCambio('Estándar');
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id]);

    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => $estandar->id, 'periodo' => 'anual', 'comentario' => 'Texto.'])
        ->assertForbidden()
        ->assertSee(ModoSoloLectura::MENSAJE_SUSPENDIDA);

    $props = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));

    expect($props['solicitud']['id'])->toBe($pendiente->id)
        ->and($props['solicitud']['estado'])->toBe('pendiente')
        ->and($props['puede_solicitar'])->toBeFalse()
        ->and(cantidadDeSolicitudesDeCambio())->toBe(1);
});

test('de baja: el RRHH no puede enviar porque solo.lectura cierra su sesión', function () {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'), atributos: ['estado' => EstadoMunicipalidad::DeBaja]);

    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => planDeCambio('Estándar')->id, 'periodo' => 'anual', 'comentario' => 'Texto.'])
        ->assertRedirect(route('login'));

    expect(cantidadDeSolicitudesDeCambio())->toBe(0);
});

test('SolicitarCambioPlan llamada directamente rechaza una municipalidad no activa sin crear filas', function (EstadoMunicipalidad $estado) {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'), atributos: ['estado' => $estado]);
    $estandar = planDeCambio('Estándar');
    app(MunicipalidadActual::class)->establecer($municipalidad);

    expect(fn () => app(SolicitarCambioPlan::class)->ejecutar($rrhh, $estandar, PeriodoContratado::Anual, 'Texto.'))
        ->toThrow(ValidationException::class);

    expect(cantidadDeSolicitudesDeCambio())->toBe(0)
        ->and(auditoriasDeCambioDePlan())->toBe([]);
})->with([
    'suspendida' => EstadoMunicipalidad::Suspendida,
    'de baja' => EstadoMunicipalidad::DeBaja,
]);

test('la pendiente de una municipalidad no activa no se aprueba: 422 sin cambios en la municipalidad', function (EstadoMunicipalidad $estado) {
    $basico = planDeCambio('Básico');
    $estandar = planDeCambio('Estándar', ['precio_anual_centimos' => 590000]);
    [$municipalidad] = municipalidadEnPlan($basico, PeriodoContratado::Mensual, ['estado' => $estado]);
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id, 'periodo_solicitado' => PeriodoContratado::Anual]);

    $this->actingAs(superAdminConDobleFactor())
        ->patchJson(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'aprobar', 'precio_esperado_centimos' => 590000])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['decision' => 'La municipalidad no está activa; la solicitud solo puede rechazarse']);

    $releida = Municipalidad::query()->findOrFail($municipalidad->id);

    expect($releida->plan_id)->toBe($basico->id)
        ->and($releida->periodo)->toBe(PeriodoContratado::Mensual)
        ->and($releida->precio_pactado_centimos)->toBe(29000)
        ->and(solicitudReleida($pendiente)->estado)->toBe(EstadoSolicitudCambioPlan::Pendiente)
        ->and(solicitudReleida($pendiente)->resuelta_en)->toBeNull()
        ->and(auditoriasDeCambioDePlan())->toBe([])
        ->and(auditoriasDeCambioDePlan('municipalidad.plan_cambiado'))->toBe([]);
})->with([
    'suspendida' => EstadoMunicipalidad::Suspendida,
    'de baja' => EstadoMunicipalidad::DeBaja,
]);

test('la pendiente de una municipalidad no activa sí se rechaza', function (EstadoMunicipalidad $estado) {
    $basico = planDeCambio('Básico');
    [$municipalidad] = municipalidadEnPlan($basico, atributos: ['estado' => $estado]);
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => planDeCambio('Estándar')->id]);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.cambios-plan.update', $pendiente->id), ['decision' => 'rechazar', 'observacion' => 'La municipalidad no está activa.'])
        ->assertSessionHasNoErrors();

    expect(solicitudReleida($pendiente)->estado)->toBe(EstadoSolicitudCambioPlan::Rechazada)
        ->and(Municipalidad::query()->findOrFail($municipalidad->id)->plan_id)->toBe($basico->id);
})->with([
    'suspendida' => EstadoMunicipalidad::Suspendida,
    'de baja' => EstadoMunicipalidad::DeBaja,
]);
