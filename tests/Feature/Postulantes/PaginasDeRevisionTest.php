<?php

use App\Models\SolicitudCorreccionIdentidad;
use App\Models\SolicitudEliminacionCuenta;
use Inertia\Testing\AssertableInertia;

test('la revisión de correcciones muestra al Súper Admin el DNI completo y el plazo de la solicitud', function () {
    $postulante = crearPostulante();
    SolicitudCorreccionIdentidad::factory()->for($postulante)->create(['campo' => 'nombres']);

    $this->actingAs(superAdminConDobleFactor())->get('/admin/correcciones')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('admin/correcciones/index')
            ->where('solicitudes.data.0.postulante.dni', $postulante->dni)
            ->has('solicitudes.data.0.revision_vence_en'));
});

test('la revisión de eliminaciones muestra al Súper Admin el DNI completo de la solicitud', function () {
    $postulante = crearPostulante();
    SolicitudEliminacionCuenta::factory()->for($postulante)->create();

    $this->actingAs(superAdminConDobleFactor())->get('/admin/eliminaciones')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('admin/eliminaciones/index')
            ->where('solicitudes.data.0.postulante.dni', $postulante->dni));
});
