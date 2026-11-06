<?php

use App\Enums\EstadoMunicipalidad;
use App\Enums\PeriodoContratado;
use App\Jobs\Concerns\ConTenant;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\CambioPlanResuelto;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

// Rojo esperado hasta T200: modelo (T196), CambioPlanResuelto y ResolverCambioPlan (T198) y la ruta del Súper Admin (T200).

beforeEach(fn () => Notification::fake());

/**
 * Municipalidad en el Básico mensual con dos RRHH activos, un RRHH desactivado y un evaluador,
 * y una solicitud pendiente al Estándar anual (590 000 céntimos).
 *
 * @return array{municipalidad: Municipalidad, activos: list<User>, excluidos: list<User>, solicitud: int}
 */
function escenarioDeCorreoDeCambio(array $atributos = []): array
{
    $estandar = Plan::factory()->conPrecios(59000, 168000, 590000)->create(['nombre' => 'Estándar']);
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Básico'), PeriodoContratado::Mensual, $atributos);
    $otroRrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad));
    $desactivado = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->desactivado());
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad));
    [, $rrhhAjeno] = municipalidadEnPlan(planDeCambio('Otro'));

    return [
        'municipalidad' => $municipalidad,
        'activos' => [$rrhh, $otroRrhh],
        'excluidos' => [$desactivado, $evaluador, $rrhhAjeno],
        'solicitud' => crearSolicitudCambioPlan($municipalidad, ['plan_solicitado_id' => $estandar->id, 'periodo_solicitado' => PeriodoContratado::Anual])->id,
    ];
}

/**
 * Texto del correo que recibió `$usuario`.
 */
function textoDelCorreoDeCambio(User $usuario): string
{
    $notificacion = Notification::sent($usuario, CambioPlanResuelto::class)->sole();
    $correo = $notificacion->toMail($usuario);

    return implode("\n", [$correo->subject, ...$correo->introLines, ...$correo->outroLines]);
}

test('aprobar notifica a cada RRHH activo de la municipalidad, con su tenantId, y a nadie más', function () {
    $escenario = escenarioDeCorreoDeCambio();

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.cambios-plan.update', $escenario['solicitud']), ['decision' => 'aprobar', 'precio_esperado_centimos' => 590000])
        ->assertSessionHasNoErrors();

    foreach ($escenario['activos'] as $rrhh) {
        Notification::assertSentTo($rrhh, CambioPlanResuelto::class, fn (CambioPlanResuelto $n): bool => $n->tenantId === $escenario['municipalidad']->id);

        expect(textoDelCorreoDeCambio($rrhh))
            ->toContain('aprob')
            ->toContain('Estándar')
            ->toContain('Anual')
            ->toContain('S/ 5,900.00')
            ->toContain('incluye IGV');
    }

    foreach ($escenario['excluidos'] as $usuario) {
        Notification::assertNotSentTo($usuario, CambioPlanResuelto::class);
    }

    Notification::assertSentTimes(CambioPlanResuelto::class, 2);
});

test('rechazar notifica a cada RRHH activo con la observación', function () {
    $escenario = escenarioDeCorreoDeCambio();

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.cambios-plan.update', $escenario['solicitud']), ['decision' => 'rechazar', 'observacion' => 'Falta el informe del área usuaria.'])
        ->assertSessionHasNoErrors();

    foreach ($escenario['activos'] as $rrhh) {
        Notification::assertSentTo($rrhh, CambioPlanResuelto::class, fn (CambioPlanResuelto $n): bool => $n->tenantId === $escenario['municipalidad']->id);

        expect(textoDelCorreoDeCambio($rrhh))
            ->toContain('rechaz')
            ->toContain('Falta el informe del área usuaria.');
    }

    foreach ($escenario['excluidos'] as $usuario) {
        Notification::assertNotSentTo($usuario, CambioPlanResuelto::class);
    }
});

test('si la transacción hace rollback no se envía ningún correo', function () {
    $escenario = escenarioDeCorreoDeCambio(['estado' => EstadoMunicipalidad::Suspendida]);

    $this->actingAs(superAdminConDobleFactor())
        ->patchJson(route('admin.cambios-plan.update', $escenario['solicitud']), ['decision' => 'aprobar', 'precio_esperado_centimos' => 590000])
        ->assertUnprocessable();

    Notification::assertNothingSent();
});

test('la notificación se encola después del commit y lleva el contexto de su municipalidad', function () {
    expect(is_subclass_of(CambioPlanResuelto::class, ShouldQueue::class))->toBeTrue()
        ->and(is_subclass_of(CambioPlanResuelto::class, ShouldDispatchAfterCommit::class))->toBeTrue()
        ->and(class_uses_recursive(CambioPlanResuelto::class))->toContain(ConTenant::class);
});
