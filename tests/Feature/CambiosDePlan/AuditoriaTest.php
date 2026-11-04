<?php

use App\Models\Auditoria;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use Illuminate\Support\Facades\Notification;

// Rojo esperado hasta T200: acciones (T197, T198) y rutas de RRHH (T199) y del Súper Admin (T200).

test('solicitar, retirar, aprobar y rechazar se auditan con la municipalidad y sin comentario ni observación', function () {
    Notification::fake();
    $basico = planDeCambio('Básico');
    $estandar = Plan::factory()->conPrecios(59000, 168000, 590000)->create(['nombre' => 'Estándar']);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    $superAdmin = superAdminConDobleFactor();
    $comentarios = ['Comentario uno del RRHH.', 'Comentario dos del RRHH.', 'Comentario tres del RRHH.'];
    $observacion = 'Observación del Súper Admin al rechazar.';

    $solicitar = function (string $comentario, string $periodo) use ($rrhh, $municipalidad, $estandar): SolicitudCambioPlan {
        $this->actingAs($rrhh)
            ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => $estandar->id, 'periodo' => $periodo, 'comentario' => $comentario])
            ->assertSessionHasNoErrors();
        app('auth')->forgetGuards();

        return consultarSinAislamiento(fn (): SolicitudCambioPlan => SolicitudCambioPlan::query()->where('estado', 'pendiente')->sole());
    };

    $retirada = $solicitar($comentarios[0], 'anual');
    $this->actingAs($rrhh)->post(route('rrhh.plan.solicitudes.retirar', [$municipalidad, $retirada->id]))->assertSessionHasNoErrors();
    app('auth')->forgetGuards();

    $rechazada = $solicitar($comentarios[1], 'anual');
    $this->actingAs($superAdmin)
        ->patch(route('admin.cambios-plan.update', $rechazada->id), ['decision' => 'rechazar', 'observacion' => $observacion])
        ->assertSessionHasNoErrors();
    app('auth')->forgetGuards();

    $aprobada = $solicitar($comentarios[2], 'trimestral');
    $this->actingAs($superAdmin)
        ->patch(route('admin.cambios-plan.update', $aprobada->id), ['decision' => 'aprobar', 'precio_esperado_centimos' => 168000])
        ->assertSessionHasNoErrors();

    $auditorias = auditoriasDeCambioDePlan();

    expect(array_map(fn (Auditoria $a): string => $a->accion, $auditorias))->toBe([
        'cambio_plan.solicitado',
        'cambio_plan.retirado',
        'cambio_plan.solicitado',
        'cambio_plan.rechazado',
        'cambio_plan.solicitado',
        'cambio_plan.aprobado',
    ]);

    foreach ($auditorias as $auditoria) {
        $texto = (string) json_encode($auditoria->detalle, JSON_UNESCAPED_UNICODE);

        expect($auditoria->tenant_id)->toBe($municipalidad->id)
            ->and($auditoria->sujeto_tipo)->toBe((new SolicitudCambioPlan)->getMorphClass())
            ->and($texto)->not->toContain($observacion);

        foreach ($comentarios as $comentario) {
            expect($texto)->not->toContain($comentario);
        }
    }

    expect(array_map(fn (Auditoria $a): ?int => $a->actor_id, $auditorias))
        ->toBe([$rrhh->id, $rrhh->id, $rrhh->id, $superAdmin->id, $rrhh->id, $superAdmin->id])
        ->and($auditorias[1]->detalle)->toBe(['solicitud_id' => $retirada->id])
        ->and($auditorias[3]->detalle)->toBe(['solicitud_id' => $rechazada->id])
        ->and(conClavesOrdenadas($auditorias[5]->detalle))->toBe(conClavesOrdenadas([
            'solicitud_id' => $aprobada->id,
            'antes' => ['plan_id' => $basico->id, 'periodo' => 'mensual'],
            'despues' => ['plan_id' => $estandar->id, 'periodo' => 'trimestral'],
            'precio_aplicado_centimos' => 168000,
        ]));
});
