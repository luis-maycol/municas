<?php

use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\Plan;

// Rojo esperado hasta T157: la ruta DELETE y EliminarPlan llegan con T156–T157.

test('un plan sin referencias se elimina y se audita sin municipalidad', function () {
    $superAdmin = superAdminConDobleFactor();
    $plan = Plan::factory()->create(['nombre' => 'Plan Temporal']);

    $this->actingAs($superAdmin)
        ->delete(route('admin.planes.destroy', $plan))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.planes.index'));

    expect(Plan::query()->whereKey($plan->id)->exists())->toBeFalse();

    $auditoria = consultarSinAislamiento(fn (): Auditoria => Auditoria::query()->where('accion', 'plan.eliminado')->sole());

    expect($auditoria->tenant_id)->toBeNull()
        ->and($auditoria->actor_id)->toBe($superAdmin->id)
        ->and($auditoria->sujeto_id)->toBe($plan->id)
        ->and($auditoria->detalle)->toBe(['nombre' => 'Plan Temporal']);
});

test('un plan asignado a una municipalidad no se elimina: solo puede ocultarse', function () {
    $plan = Plan::factory()->create();
    Municipalidad::factory()->for($plan)->create();

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.planes.index'))
        ->delete(route('admin.planes.destroy', $plan))
        ->assertSessionHasErrors(['plan' => 'Este plan está en uso; solo puede ocultarse']);

    expect(Plan::query()->whereKey($plan->id)->exists())->toBeTrue()
        ->and(consultarSinAislamiento(fn (): int => Auditoria::query()->where('accion', 'plan.eliminado')->count()))->toBe(0);
});
