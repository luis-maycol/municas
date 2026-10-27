<?php

use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T051: estas pruebas pasan por las rutas de /admin/planes.

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDePlan(array $cambios = []): array
{
    return [
        'nombre' => 'Plan Provincial',
        'max_convocatorias_activas' => 5,
        'max_usuarios' => 20,
        'max_almacenamiento_mb' => 2048,
        ...$cambios,
    ];
}

/**
 * @return Collection<int, Auditoria>
 */
function auditoriasDePlan(string $accion): Collection
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Collection => Auditoria::query()->where('accion', $accion)->get(),
    );
}

test('el Súper Admin lista los planes', function () {
    Plan::factory()->create(['nombre' => 'Plan Distrital']);

    $this->actingAs(superAdminConDobleFactor())
        ->get(route('admin.planes.index'))
        ->assertOk();
});

test('el Súper Admin crea un plan y se audita sin tenant', function () {
    $this->actingAs(superAdminConDobleFactor())
        ->post(route('admin.planes.store'), datosDePlan())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.planes.index'));

    $plan = Plan::query()->where('nombre', 'Plan Provincial')->firstOrFail();
    expect($plan->max_usuarios)->toBe(20);

    $auditorias = auditoriasDePlan('plan.creado');
    expect($auditorias)->toHaveCount(1)
        ->and($auditorias->first()->tenant_id)->toBeNull()
        ->and($auditorias->first()->sujeto_id)->toBe($plan->id);
});

test('el Súper Admin edita un plan y se audita sin tenant con los límites antes y después', function () {
    $plan = Plan::factory()->create(['nombre' => 'Plan Distrital', 'max_usuarios' => 10]);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.planes.update', $plan), datosDePlan(['nombre' => 'Plan Distrital', 'max_usuarios' => 30]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.planes.index'));

    expect($plan->refresh()->max_usuarios)->toBe(30);

    $auditorias = auditoriasDePlan('plan.actualizado');
    expect($auditorias)->toHaveCount(1)
        ->and($auditorias->first()->tenant_id)->toBeNull()
        ->and($auditorias->first()->detalle['antes']['max_usuarios'])->toBe(10)
        ->and($auditorias->first()->detalle['despues']['max_usuarios'])->toBe(30);
});

test('los límites del formulario llegan como texto y la auditoría los guarda como enteros', function () {
    $plan = Plan::factory()->create(['nombre' => 'Plan Distrital', 'max_usuarios' => 2]);

    $this->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.planes.update', $plan), [
            'nombre' => 'Plan Distrital',
            'max_convocatorias_activas' => (string) $plan->max_convocatorias_activas,
            'max_usuarios' => '15',
            'max_almacenamiento_mb' => (string) $plan->max_almacenamiento_mb,
        ])
        ->assertSessionHasNoErrors();

    $detalle = auditoriasDePlan('plan.actualizado')->sole()->detalle;

    expect($detalle['antes']['max_usuarios'])->toBe(2)
        ->and($detalle['despues']['max_usuarios'])->toBe(15)
        ->and($detalle['despues']['max_convocatorias_activas'])->toBe($plan->max_convocatorias_activas)
        ->and($detalle['despues']['max_almacenamiento_mb'])->toBe($plan->max_almacenamiento_mb);
});

test('la auditoría muestra el cambio de un plan como pares legibles y no como JSON', function () {
    $superAdmin = superAdminConDobleFactor();
    $plan = Plan::factory()->create(['nombre' => 'Plan Distrital', 'max_usuarios' => 2]);

    $this->actingAs($superAdmin)
        ->patch(route('admin.planes.update', $plan), datosDePlan([
            'nombre' => 'Plan Distrital',
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => '15',
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
        ]))
        ->assertSessionHasNoErrors();

    $this->actingAs($superAdmin)
        ->get(route('admin.auditoria.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('registros.data.0.accion', 'Plan actualizado')
            ->where('registros.data.0.cambios', [['campo' => 'Máx. usuarios', 'antes' => 2, 'despues' => 15]]));
});

test('un límite menor que 1 se rechaza y no se crea el plan', function (string $campo, int $valor) {
    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.planes.create'))
        ->post(route('admin.planes.store'), datosDePlan([$campo => $valor]))
        ->assertSessionHasErrors($campo);

    expect(Plan::query()->count())->toBe(0)
        ->and(auditoriasDePlan('plan.creado'))->toHaveCount(0);
})->with([
    'convocatorias en 0' => ['max_convocatorias_activas', 0],
    'usuarios en 0' => ['max_usuarios', 0],
    'almacenamiento negativo' => ['max_almacenamiento_mb', -5],
]);

test('el nombre del plan es único', function () {
    Plan::factory()->create(['nombre' => 'Plan Provincial']);

    $this->actingAs(superAdminConDobleFactor())
        ->from(route('admin.planes.create'))
        ->post(route('admin.planes.store'), datosDePlan())
        ->assertSessionHasErrors('nombre');

    expect(Plan::query()->count())->toBe(1);
});

test('el personal de RRHH y los postulantes no administran planes', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): User => User::factory()->rrhh($municipalidad)->conDobleFactor()->create(),
    );

    foreach ([$rrhh, crearUsuarioGlobal()] as $usuario) {
        $this->actingAs($usuario)->get(route('admin.planes.index'))->assertForbidden();
        $this->actingAs($usuario)->post(route('admin.planes.store'), datosDePlan())->assertForbidden();
    }

    expect(Plan::query()->where('nombre', 'Plan Provincial')->exists())->toBeFalse();
});
