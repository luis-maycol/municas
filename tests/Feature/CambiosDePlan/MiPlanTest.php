<?php

use App\Enums\EstadoMunicipalidad;
use App\Enums\PeriodoContratado;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\CatalogoDePlanes;
use App\Services\MetricasDeUso;

// Rojo esperado hasta T199: modelo (T196), acciones (T197) y MiPlanController con rrhh.plan.show (T199).

test('Mi plan envía el plan contratado con periodo, precio pactado y límites, y el uso frente a cada límite', function () {
    $basico = planDeCambio('Básico', ['max_usuarios' => 5, 'max_convocatorias_activas' => 2, 'max_almacenamiento_mb' => 2048]);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico, PeriodoContratado::Trimestral);
    ocuparAlmacenamiento($municipalidad, 3 * 1024 * 1024);
    crearUsuarioGlobal(User::factory()->evaluador($municipalidad));
    consultarSinAislamiento(fn () => Invitacion::factory()->create(['tenant_id' => $municipalidad->id]));

    $props = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));

    expect($props['plan_contratado'])->toBe([
        'id' => $basico->id,
        'nombre' => 'Básico',
        'periodo' => 'trimestral',
        'periodo_etiqueta' => 'Trimestral',
        'precio_pactado_centimos' => 83000,
        'max_usuarios' => 5,
        'max_convocatorias_activas' => 2,
        'max_almacenamiento_mb' => 2048,
    ])
        ->and($props['uso'])->toBe(consultarSinAislamiento(fn (): array => app(MetricasDeUso::class)->porMunicipalidad($municipalidad->fresh())))
        ->and($props['uso']['usuarios'])->toBe(3)
        ->and($props['uso']['almacenamiento_bytes'])->toBe(3 * 1024 * 1024);
});

test('el precio pactado es el de la municipalidad, no el precio de lista actual del plan', function () {
    $basico = planDeCambio('Básico');
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico, PeriodoContratado::Anual);
    $basico->forceFill(['precio_anual_centimos' => 310000])->save();

    $props = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));

    expect($props['plan_contratado']['precio_pactado_centimos'])->toBe(290000);
});

test('planes contiene solo los visibles con exactamente los campos del catálogo de la landing', function () {
    $basico = planDeCambio('Básico', ['orden' => 1]);
    planDeCambio('Estándar', ['orden' => 2, 'recomendado' => true]);
    planDeCambio('Plan Retirado', ['orden' => 0, 'visible' => false]);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);

    $planes = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)))['planes'];

    expect(array_column($planes, 'nombre'))->toBe(['Básico', 'Estándar'])
        ->and($planes)->toBe(app(CatalogoDePlanes::class)->visibles());

    foreach ($planes as $plan) {
        expect(array_keys($plan))->toBe(['id', 'nombre', 'descripcion', 'recomendado', 'max_usuarios', 'max_convocatorias_activas', 'max_almacenamiento_mb', 'precios']);
    }
});

test('un plan oculto no aparece en ninguna parte del JSON, ni siquiera como plan de una solicitud propia', function () {
    $basico = planDeCambio('Básico');
    $oculto = planDeCambio('PlanOcultoNuncaVistoQ7');
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $oculto->id]);
    $oculto->forceFill(['visible' => false])->save();

    $respuesta = $this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad))->assertOk();

    expect($respuesta->getContent())->not->toContain('PlanOcultoNuncaVistoQ7')
        ->and(json_encode(propsDeInertia($respuesta), JSON_UNESCAPED_UNICODE))->not->toContain('"version"');
});

test('un plan oculto que es el contratado sí aparece, solo como plan contratado', function () {
    $propioOculto = planDeCambio('PlanPropioOcultoK2', ['visible' => false]);
    planDeCambio('Básico');
    [$municipalidad, $rrhh] = municipalidadEnPlan($propioOculto);

    $props = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));

    expect($props['plan_contratado']['nombre'])->toBe('PlanPropioOcultoK2')
        ->and(array_column($props['planes'], 'nombre'))->toBe(['Básico']);
});

test('sin solicitudes: solicitud nula y puede solicitar', function () {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'));

    $props = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));

    expect($props['solicitud'])->toBeNull()
        ->and($props['puede_solicitar'])->toBeTrue();
});

test('con una pendiente la envía con su fecha de envío y no permite solicitar otra', function () {
    $basico = planDeCambio('Básico');
    $estandar = planDeCambio('Estándar');
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    $pendiente = crearSolicitudCambioPlan($municipalidad, [
        'plan_solicitado_id' => $estandar->id,
        'periodo_solicitado' => PeriodoContratado::Anual,
        'comentario' => 'Necesitamos más usuarios para el área de logística.',
        'enviada_en' => '2026-11-02 15:00:00.000000',
    ]);

    $props = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));

    expect($props['solicitud'])->toMatchArray([
        'id' => $pendiente->id,
        'estado' => 'pendiente',
        'plan_solicitado' => 'Estándar',
        'periodo_solicitado' => 'anual',
        'comentario' => 'Necesitamos más usuarios para el área de logística.',
        'enviada_en' => '2026-11-02T15:00:00+00:00',
        'observacion' => null,
    ])
        ->and($props['puede_solicitar'])->toBeFalse();
});

test('sin pendiente envía la última resuelta con su observación y permite solicitar', function () {
    $basico = planDeCambio('Básico');
    $estandar = planDeCambio('Estándar');
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    $superAdmin = superAdminConDobleFactor();
    crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id, 'enviada_en' => '2026-10-01 10:00:00'], fn ($f) => $f->rechazada($superAdmin, 'Primera observación.'));
    $ultima = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id, 'enviada_en' => '2026-10-20 10:00:00'], fn ($f) => $f->rechazada($superAdmin, 'Falta el informe del área usuaria.'));

    $props = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));

    expect($props['solicitud'])->toMatchArray([
        'id' => $ultima->id,
        'estado' => 'rechazada',
        'observacion' => 'Falta el informe del área usuaria.',
    ])
        ->and($props['puede_solicitar'])->toBeTrue();
});

test('una municipalidad suspendida ve Mi plan sin poder solicitar', function () {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'), atributos: ['estado' => EstadoMunicipalidad::Suspendida]);

    $props = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));

    expect($props['puede_solicitar'])->toBeFalse();
});

test('un evaluador recibe 403 en Mi plan (rol insuficiente)', function () {
    [$municipalidad] = municipalidadEnPlan(planDeCambio('Básico'));
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());

    $this->actingAs($evaluador)->get(route('rrhh.plan.show', $municipalidad))->assertForbidden();
});

test('un RRHH de otra municipalidad con el slug ajeno recibe 404', function () {
    $basico = planDeCambio('Básico');
    [$ajena] = municipalidadEnPlan($basico);
    [, $rrhhPropio] = municipalidadEnPlan($basico);

    $this->actingAs($rrhhPropio)->get(route('rrhh.plan.show', $ajena))->assertNotFound();
    expect(Municipalidad::query()->count())->toBe(2);
});
