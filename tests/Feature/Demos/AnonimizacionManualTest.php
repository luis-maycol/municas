<?php

use App\Enums\EstadoSolicitudDemo;
use App\Models\Auditoria;
use App\Models\SolicitudDemo;

// Rojo esperado hasta T184: modelo (T178), AnonimizarSolicitudDemo (T183) y ruta `admin.demos.anonimizar` (T184).

/**
 * @return list<Auditoria>
 */
function auditoriasDeAnonimizacionManual(): array
{
    return consultarSinAislamiento(fn (): array => Auditoria::query()->where('accion', 'demo.anonimizada')->get()->all());
}

test('el Súper Admin anonimiza una solicitud: vacía los cinco campos, conserva el resto y audita sin datos personales', function () {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->atendida($superAdmin)->create(['nota' => 'Pidió la eliminación por correo.']);

    $this->actingAs($superAdmin)
        ->post(route('admin.demos.anonimizar', $solicitud))
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Solicitud anonimizada.']);

    $anonimizada = $solicitud->fresh();
    expect($anonimizada->nombre)->toBeNull()
        ->and($anonimizada->cargo)->toBeNull()
        ->and($anonimizada->correo)->toBeNull()
        ->and($anonimizada->celular)->toBeNull()
        ->and($anonimizada->mensaje)->toBeNull()
        ->and($anonimizada->anonimizada_en)->not->toBeNull()
        ->and($anonimizada->municipalidad_declarada)->toBe($solicitud->municipalidad_declarada)
        ->and($anonimizada->estado)->toBe(EstadoSolicitudDemo::Atendida)
        ->and($anonimizada->nota)->toBe('Pidió la eliminación por correo.')
        ->and($anonimizada->atendida_por)->toBe($superAdmin->id)
        ->and($anonimizada->recibida_en->equalTo($solicitud->recibida_en))->toBeTrue();

    $auditoria = collect(auditoriasDeAnonimizacionManual())->sole();
    expect($auditoria->tenant_id)->toBeNull()
        ->and($auditoria->actor_id)->toBe($superAdmin->id)
        ->and($auditoria->detalle)->toBe(['solicitud_id' => $solicitud->id]);

    $texto = (string) json_encode($auditoria->detalle, JSON_UNESCAPED_UNICODE);
    foreach (array_filter([$solicitud->nombre, $solicitud->correo, $solicitud->celular, $solicitud->mensaje, $solicitud->cargo]) as $dato) {
        expect($texto)->not->toContain($dato);
    }
});

test('anonimizar una solicitud ya anonimizada informa sin cambios ni auditoría nueva', function () {
    $superAdmin = superAdminConDobleFactor();
    $solicitud = SolicitudDemo::factory()->create();

    $this->actingAs($superAdmin)->post(route('admin.demos.anonimizar', $solicitud));
    $primera = $solicitud->fresh();

    $this->actingAs($superAdmin)
        ->post(route('admin.demos.anonimizar', $solicitud))
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'Esta solicitud ya estaba anonimizada.']);

    expect($solicitud->fresh()->toArray())->toBe($primera->toArray())
        ->and(auditoriasDeAnonimizacionManual())->toHaveCount(1);
});
