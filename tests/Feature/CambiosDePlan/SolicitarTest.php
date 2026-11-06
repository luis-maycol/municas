<?php

use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\PeriodoContratado;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;

// Rojo esperado hasta T199: modelo y policy (T196), request y acciones (T197) y MiPlanController con sus rutas (T199).

/**
 * @return list<SolicitudCambioPlan>
 */
function solicitudesDeCambioDePlan(): array
{
    return consultarSinAislamiento(fn (): array => SolicitudCambioPlan::query()->orderBy('id')->get()->all());
}

function planId(string $nombre): int
{
    return Plan::query()->where('nombre', $nombre)->value('id');
}

test('RRHH envía un plan visible, periodo y comentario: queda pendiente con las copias actuales, la hora de la BD y su auditoría', function () {
    $basico = planDeCambio('Básico');
    $estandar = planDeCambio('Estándar');
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico, PeriodoContratado::Mensual);
    $reloj = app(RelojDeBaseDeDatos::class);
    $antes = $reloj->ahora();

    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), [
            'plan_id' => $estandar->id,
            'periodo' => 'anual',
            'comentario' => 'Abriremos convocatorias en tres áreas este año.',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('rrhh.plan.show', $municipalidad));

    $despues = $reloj->ahora();
    $solicitud = collect(solicitudesDeCambioDePlan())->sole();

    expect($solicitud->tenant_id)->toBe($municipalidad->id)
        ->and($solicitud->estado)->toBe(EstadoSolicitudCambioPlan::Pendiente)
        ->and($solicitud->solicitada_por)->toBe($rrhh->id)
        ->and($solicitud->plan_actual_id)->toBe($basico->id)
        ->and($solicitud->periodo_actual)->toBe(PeriodoContratado::Mensual)
        ->and($solicitud->precio_actual_centimos)->toBe(29000)
        ->and($solicitud->plan_solicitado_id)->toBe($estandar->id)
        ->and($solicitud->periodo_solicitado)->toBe(PeriodoContratado::Anual)
        ->and($solicitud->comentario)->toBe('Abriremos convocatorias en tres áreas este año.')
        ->and($solicitud->enviada_en->betweenIncluded($antes, $despues))->toBeTrue();

    $auditoria = collect(auditoriasDeCambioDePlan())->sole();

    expect($auditoria->accion)->toBe('cambio_plan.solicitado')
        ->and($auditoria->tenant_id)->toBe($municipalidad->id)
        ->and($auditoria->actor_id)->toBe($rrhh->id)
        ->and(conClavesOrdenadas($auditoria->detalle))->toBe(conClavesOrdenadas([
            'solicitud_id' => $solicitud->id,
            'plan_actual_id' => $basico->id,
            'periodo_actual' => 'mensual',
            'plan_solicitado_id' => $estandar->id,
            'periodo_solicitado' => 'anual',
        ]))
        ->and((string) json_encode($auditoria->detalle, JSON_UNESCAPED_UNICODE))->not->toContain('Abriremos convocatorias');
});

test('el mismo plan con otro periodo es una combinación válida', function () {
    $basico = planDeCambio('Básico');
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico, PeriodoContratado::Mensual);

    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => $basico->id, 'periodo' => 'anual', 'comentario' => 'Pagaremos el año completo.'])
        ->assertSessionHasNoErrors();

    expect(solicitudesDeCambioDePlan())->toHaveCount(1);
});

test('una solicitud inválida responde 422 en el campo, con el motivo, y no crea nada', function (Closure $datos, string $campo) {
    $basico = planDeCambio('Básico');
    planDeCambio('Estándar');
    planDeCambio('Plan Oculto', ['visible' => false]);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico, PeriodoContratado::Mensual);

    $respuesta = $this->actingAs($rrhh)
        ->postJson(route('rrhh.plan.solicitudes.store', $municipalidad), $datos())
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect($respuesta->json("errors.{$campo}.0"))->toBeString()->not->toBe('')
        ->and(solicitudesDeCambioDePlan())->toBe([])
        ->and(auditoriasDeCambioDePlan())->toBe([]);
})->with([
    'plan oculto' => [fn (): array => ['plan_id' => planId('Plan Oculto'), 'periodo' => 'anual', 'comentario' => 'Texto.'], 'plan_id'],
    'plan inexistente' => [fn (): array => ['plan_id' => 999999, 'periodo' => 'anual', 'comentario' => 'Texto.'], 'plan_id'],
    'misma combinación' => [fn (): array => ['plan_id' => planId('Básico'), 'periodo' => 'mensual', 'comentario' => 'Texto.'], 'plan_id'],
    'periodo inválido' => [fn (): array => ['plan_id' => planId('Estándar'), 'periodo' => 'semestral', 'comentario' => 'Texto.'], 'periodo'],
    'comentario vacío' => [fn (): array => ['plan_id' => planId('Estándar'), 'periodo' => 'anual', 'comentario' => ''], 'comentario'],
    'comentario de 1 001' => [fn (): array => ['plan_id' => planId('Estándar'), 'periodo' => 'anual', 'comentario' => str_repeat('a', 1001)], 'comentario'],
]);

test('el comentario admite 1 000 caracteres', function () {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'));
    $estandar = planDeCambio('Estándar');

    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => $estandar->id, 'periodo' => 'anual', 'comentario' => str_repeat('a', 1000)])
        ->assertSessionHasNoErrors();

    expect(solicitudesDeCambioDePlan())->toHaveCount(1);
});

test('un evaluador recibe 403 al solicitar (rol insuficiente) y no se crea nada', function () {
    [$municipalidad] = municipalidadEnPlan(planDeCambio('Básico'));
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());

    $this->actingAs($evaluador)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => planDeCambio('Estándar')->id, 'periodo' => 'anual', 'comentario' => 'Texto.'])
        ->assertForbidden();

    expect(solicitudesDeCambioDePlan())->toBe([]);
});

test('el tenant_id enviado en la petición se ignora', function () {
    $basico = planDeCambio('Básico');
    [$ajena] = municipalidadEnPlan($basico);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);

    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), [
            'plan_id' => planDeCambio('Estándar')->id,
            'periodo' => 'anual',
            'comentario' => 'Texto.',
            'tenant_id' => $ajena->id,
        ])
        ->assertSessionHasNoErrors();

    expect(collect(solicitudesDeCambioDePlan())->sole()->tenant_id)->toBe($municipalidad->id);
});

test('quien la envió u otro RRHH de la misma municipalidad la retira: queda retirada con la hora de la BD y su auditoría', function (bool $otroRrhh) {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'));
    $solicitud = crearSolicitudCambioPlan($municipalidad, ['solicitada_por' => $rrhh->id, 'plan_solicitado_id' => planDeCambio('Estándar')->id]);
    $quienRetira = $otroRrhh ? crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor()) : $rrhh;
    $reloj = app(RelojDeBaseDeDatos::class);
    $antes = $reloj->ahora();

    $this->actingAs($quienRetira)
        ->post(route('rrhh.plan.solicitudes.retirar', [$municipalidad, $solicitud->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('rrhh.plan.show', $municipalidad));

    $retirada = solicitudReleida($solicitud);

    expect($retirada->estado)->toBe(EstadoSolicitudCambioPlan::Retirada)
        ->and($retirada->retirada_por)->toBe($quienRetira->id)
        ->and($retirada->retirada_en->betweenIncluded($antes, $reloj->ahora()))->toBeTrue();

    $auditoria = collect(auditoriasDeCambioDePlan())->sole();

    expect($auditoria->accion)->toBe('cambio_plan.retirado')
        ->and($auditoria->tenant_id)->toBe($municipalidad->id)
        ->and($auditoria->actor_id)->toBe($quienRetira->id)
        ->and($auditoria->detalle)->toBe(['solicitud_id' => $solicitud->id]);
})->with([
    'quien la envió' => false,
    'otro RRHH de la misma municipalidad' => true,
]);

test('retirar la solicitud de otra municipalidad responde 404 y no la cambia', function () {
    $basico = planDeCambio('Básico');
    [$ajena] = municipalidadEnPlan($basico);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    $ajenaPendiente = crearSolicitudCambioPlan($ajena, ['plan_solicitado_id' => planDeCambio('Estándar')->id]);

    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.retirar', [$municipalidad, $ajenaPendiente->id]))
        ->assertNotFound();

    expect(solicitudReleida($ajenaPendiente)->estado)->toBe(EstadoSolicitudCambioPlan::Pendiente)
        ->and(auditoriasDeCambioDePlan())->toBe([]);
});

test('retirar una solicitud que ya no está pendiente responde 422 y no la cambia', function (string $estado) {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'));
    $superAdmin = superAdminConDobleFactor();
    $solicitud = crearSolicitudCambioPlan(
        $municipalidad,
        ['plan_solicitado_id' => planDeCambio('Estándar')->id],
        fn ($factory) => match ($estado) {
            'aprobada' => $factory->aprobada($superAdmin),
            'rechazada' => $factory->rechazada($superAdmin),
            'retirada' => $factory->retirada($rrhh),
        },
    );

    $this->actingAs($rrhh)
        ->postJson(route('rrhh.plan.solicitudes.retirar', [$municipalidad, $solicitud->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['estado' => 'La solicitud ya no está pendiente']);

    expect(solicitudReleida($solicitud)->estado->value)->toBe($estado)
        ->and(auditoriasDeCambioDePlan())->toBe([]);
})->with(['aprobada', 'rechazada', 'retirada']);

test('un evaluador recibe 403 al retirar (rol insuficiente)', function () {
    [$municipalidad] = municipalidadEnPlan(planDeCambio('Básico'));
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $solicitud = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => planDeCambio('Estándar')->id]);

    $this->actingAs($evaluador)
        ->post(route('rrhh.plan.solicitudes.retirar', [$municipalidad, $solicitud->id]))
        ->assertForbidden();

    expect(solicitudReleida($solicitud)->estado)->toBe(EstadoSolicitudCambioPlan::Pendiente);
});
