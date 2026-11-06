<?php

use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;

// Rojo esperado hasta T157: la ruta DELETE /admin/planes/{plan} llega con T157.

test('solo el Súper Admin administra planes: los demás reciben 403 sin cambios', function (string $tipoDeCuenta) {
    $municipalidad = Municipalidad::factory()->create();
    $usuario = match ($tipoDeCuenta) {
        'rrhh' => crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor()),
        'evaluador' => crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor()),
        'postulante' => crearUsuarioGlobal(),
    };
    $plan = Plan::factory()->conPrecios(59000, 168000, 590000)->create(['nombre' => 'Estándar']);
    $libre = Plan::factory()->create(['nombre' => 'Sin uso']);
    $auditoriasAntes = consultarSinAislamiento(fn (): int => Auditoria::query()->count());

    $this->actingAs($usuario)->get(route('admin.planes.index'))->assertForbidden();
    $this->actingAs($usuario)->post(route('admin.planes.store'), [
        'nombre' => 'Plan Pirata',
        'max_convocatorias_activas' => 1,
        'max_usuarios' => 1,
        'max_almacenamiento_mb' => 1,
        ...camposNuevosDePlan(),
    ])->assertForbidden();
    $this->actingAs($usuario)->patch(route('admin.planes.update', $plan), [
        'nombre' => 'Estándar',
        'max_convocatorias_activas' => $plan->max_convocatorias_activas,
        'max_usuarios' => $plan->max_usuarios,
        'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
        ...camposNuevosDePlan($plan),
        'precio_anual' => '1',
    ])->assertForbidden();
    $this->actingAs($usuario)->delete(route('admin.planes.destroy', $libre))->assertForbidden();

    expect(Plan::query()->where('nombre', 'Plan Pirata')->exists())->toBeFalse()
        ->and(Plan::query()->whereKey($libre->id)->exists())->toBeTrue()
        ->and($plan->refresh()->precio_anual_centimos)->toBe(590000)
        ->and($plan->version)->toBe(1)
        ->and(consultarSinAislamiento(fn (): int => Auditoria::query()->count()))->toBe($auditoriasAntes);
})->with(['rrhh', 'evaluador', 'postulante']);
