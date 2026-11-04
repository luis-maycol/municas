<?php

use App\Enums\EstadoSolicitudCambioPlan;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

// Rojo esperado hasta T199: columna generada y UNIQUE (T196), SolicitarCambioPlan (T197) y rutas (T199).

/**
 * Estados de las solicitudes de cambio de plan de una municipalidad, en orden de creación.
 *
 * @return list<string>
 */
function estadosDeSolicitudesDe(int $tenantId): array
{
    return consultarSinAislamiento(fn (): array => SolicitudCambioPlan::query()
        ->where('tenant_id', $tenantId)
        ->orderBy('id')
        ->pluck('estado')
        ->map(fn (EstadoSolicitudCambioPlan $estado): string => $estado->value)
        ->all());
}

test('con una pendiente, otro RRHH de la misma municipalidad recibe 422 con el mensaje y no se crea otra', function () {
    [$municipalidad] = municipalidadEnPlan(planDeCambio('Básico'));
    $estandar = planDeCambio('Estándar');
    crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id]);
    $otroRrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());

    $this->actingAs($otroRrhh)
        ->postJson(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => $estandar->id, 'periodo' => 'anual', 'comentario' => 'Texto.'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['plan_id' => 'Ya hay una solicitud de cambio de plan pendiente']);

    expect(estadosDeSolicitudesDe($municipalidad->id))->toBe(['pendiente']);
});

test('una segunda pendiente insertada directamente choca con el UNIQUE de pendiente_por_tenant', function () {
    [$municipalidad] = municipalidadEnPlan(planDeCambio('Básico'));
    $estandar = planDeCambio('Estándar');
    crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id]);

    expect(fn () => crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id]))
        ->toThrow(UniqueConstraintViolationException::class);

    expect(estadosDeSolicitudesDe($municipalidad->id))->toBe(['pendiente']);
});

test('las solicitudes no pendientes no ocupan el lugar de la pendiente', function () {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'));
    $estandar = planDeCambio('Estándar');
    $superAdmin = superAdminConDobleFactor();
    crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id], fn ($f) => $f->aprobada($superAdmin));
    crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id], fn ($f) => $f->rechazada($superAdmin));
    crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id], fn ($f) => $f->retirada($rrhh));
    crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id]);

    expect(estadosDeSolicitudesDe($municipalidad->id))->toBe(['aprobada', 'rechazada', 'retirada', 'pendiente']);
});

test('tras retirar la pendiente se puede enviar otra', function () {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'));
    $estandar = planDeCambio('Estándar');
    $pendiente = crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id]);

    $this->actingAs($rrhh)->post(route('rrhh.plan.solicitudes.retirar', [$municipalidad, $pendiente->id]))->assertSessionHasNoErrors();
    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => $estandar->id, 'periodo' => 'trimestral', 'comentario' => 'Nueva solicitud.'])
        ->assertSessionHasNoErrors();

    expect(estadosDeSolicitudesDe($municipalidad->id))->toBe(['retirada', 'pendiente']);
});

test('la pendiente de otra municipalidad no afecta a esta', function () {
    $basico = planDeCambio('Básico');
    $estandar = planDeCambio('Estándar');
    [$ajena] = municipalidadEnPlan($basico);
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    crearSolicitudCambioPlan($ajena, ['plan_solicitado_id' => $estandar->id]);

    $this->actingAs($rrhh)
        ->post(route('rrhh.plan.solicitudes.store', $municipalidad), ['plan_id' => $estandar->id, 'periodo' => 'anual', 'comentario' => 'Texto.'])
        ->assertSessionHasNoErrors();

    expect(estadosDeSolicitudesDe($municipalidad->id))->toBe(['pendiente'])
        ->and(estadosDeSolicitudesDe($ajena->id))->toBe(['pendiente']);
});

test('eliminar un plan referido por una solicitud responde 422 de T156 y el plan sigue existiendo', function (string $referencia) {
    $basico = planDeCambio('Básico');
    $otro = Plan::factory()->create();
    [$municipalidad] = municipalidadEnPlan($basico);
    $referido = planDeCambio('Plan Referido');
    $superAdmin = superAdminConDobleFactor();
    crearSolicitudCambioPlan($municipalidad, [
        'plan_actual_id' => $referencia === 'plan_actual_id' ? $referido->id : $otro->id,
        'plan_solicitado_id' => $referencia === 'plan_solicitado_id' ? $referido->id : $otro->id,
    ], fn ($f) => $f->rechazada($superAdmin));

    $this->actingAs($superAdmin)
        ->deleteJson(route('admin.planes.destroy', $referido))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['plan' => 'Este plan está en uso; solo puede ocultarse']);

    expect(Plan::query()->whereKey($referido->id)->exists())->toBeTrue();
})->with(['plan_actual_id', 'plan_solicitado_id']);
