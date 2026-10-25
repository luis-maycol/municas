<?php

use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\MunicipalidadActual;

/**
 * @param  array<string, mixed>  $atributos
 */
function registrarAuditoriaDePrueba(Municipalidad $municipalidad, array $atributos): Auditoria
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Auditoria => Auditoria::factory()->create(['tenant_id' => $municipalidad->id, ...$atributos]),
    );
}

test('RRHH ve solo la auditoría de su municipalidad, incluidas las acciones del Súper Admin sin su nombre', function () {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor()->state(['name' => 'Rosa Huaman']));
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($propia)->state(['name' => 'Carmen Ccente']));
    $superAdmin = crearUsuarioGlobal(User::factory()->superAdmin()->state(['name' => 'Nombre Del Super Admin']));

    registrarAuditoriaDePrueba($propia, ['actor_id' => $superAdmin->id, 'accion' => 'municipalidad.registrada', 'sujeto_tipo' => $propia->getMorphClass(), 'sujeto_id' => $propia->id]);
    registrarAuditoriaDePrueba($propia, ['actor_id' => $rrhh->id, 'accion' => 'usuario.desactivado', 'sujeto_tipo' => $evaluador->getMorphClass(), 'sujeto_id' => $evaluador->id]);
    registrarAuditoriaDePrueba($ajena, ['actor_id' => null, 'accion' => 'municipalidad.suspendida']);

    $respuesta = $this->actingAs($rrhh)
        ->get("/{$propia->slug}/rrhh/auditoria")
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->component('rrhh/auditoria/index')
            ->has('registros.data', 2));

    $filas = collect($respuesta->viewData('page')['props']['registros']['data'])
        ->map(fn (array $fila): array => [$fila['quien'], $fila['accion'], $fila['sujeto']])
        ->sortBy(1)
        ->values()
        ->all();

    expect($filas)->toBe([
        ['Administración de MuniCAS', 'Municipalidad registrada', $propia->razon_social],
        ['Rosa Huaman', 'Usuario desactivado', 'Usuario: Carmen Ccente'],
    ])->and($respuesta->getContent())->not->toContain('Nombre Del Super Admin')
        ->not->toContain($ajena->razon_social);
});

test('un evaluador no ve la auditoría y la de otra municipalidad responde 404', function () {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($propia)->conDobleFactor());
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());

    $this->actingAs($evaluador)->get("/{$propia->slug}/rrhh/auditoria")->assertForbidden();
    $this->actingAs($rrhh)->get("/{$ajena->slug}/rrhh/auditoria")->assertNotFound();
});
