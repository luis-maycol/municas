<?php

use App\Models\Auditoria;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

// Rojo esperado hasta T157: el recomendado único se gestiona en GuardarPlan (T155).

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function formularioDelPlanActual(Plan $plan, array $cambios = []): array
{
    return [
        'nombre' => $plan->nombre,
        'max_convocatorias_activas' => $plan->max_convocatorias_activas,
        'max_usuarios' => $plan->max_usuarios,
        'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
        ...camposNuevosDePlan($plan),
        ...$cambios,
    ];
}

/**
 * @return Collection<int, Auditoria>
 */
function auditoriasDeActualizacionDePlan(): Collection
{
    return consultarSinAislamiento(fn (): Collection => Auditoria::query()->where('accion', 'plan.actualizado')->orderBy('id')->get());
}

test('marcar otro plan como recomendado quita la marca al anterior y audita ambos cambios', function () {
    $estandar = Plan::factory()->recomendado()->create(['nombre' => 'Estándar']);
    $provincial = Plan::factory()->create(['nombre' => 'Provincial']);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.planes.update', $provincial), formularioDelPlanActual($provincial, ['recomendado' => '1']))
        ->assertSessionHasNoErrors();

    expect($provincial->refresh()->recomendado)->toBeTrue()
        ->and($estandar->refresh()->recomendado)->toBeFalse();

    $auditorias = auditoriasDeActualizacionDePlan()->keyBy('sujeto_id');

    expect($auditorias)->toHaveCount(2)
        ->and(conClavesOrdenadas($auditorias->get($estandar->id)?->detalle))->toBe(['antes' => ['recomendado' => true], 'despues' => ['recomendado' => false]])
        ->and(conClavesOrdenadas($auditorias->get($provincial->id)?->detalle))->toBe(['antes' => ['recomendado' => false], 'despues' => ['recomendado' => true]])
        ->and($auditorias->pluck('tenant_id')->unique()->all())->toBe([null]);
});

test('ocultar el plan recomendado le quita la marca', function () {
    $estandar = Plan::factory()->recomendado()->create();

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.planes.update', $estandar), formularioDelPlanActual($estandar, ['visible' => '0']))
        ->assertSessionHasNoErrors();

    $estandar->refresh();

    expect($estandar->visible)->toBeFalse()
        ->and($estandar->recomendado)->toBeFalse();
});

test('un plan oculto no puede marcarse como recomendado', function () {
    $oculto = Plan::factory()->oculto()->create();

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.planes.edit', $oculto))
        ->patch(route('admin.planes.update', $oculto), formularioDelPlanActual($oculto, ['visible' => '0', 'recomendado' => '1']))
        ->assertSessionHasErrors('recomendado');

    expect($oculto->refresh()->recomendado)->toBeFalse()
        ->and(auditoriasDeActualizacionDePlan())->toHaveCount(0);
});

test('la base de datos no admite dos planes recomendados', function () {
    Plan::factory()->recomendado()->create();

    expect(fn () => Plan::factory()->recomendado()->create())
        ->toThrow(UniqueConstraintViolationException::class);
});
