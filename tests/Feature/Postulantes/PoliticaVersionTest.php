<?php

use App\Models\FormacionAcademica;
use App\Models\Municipalidad;
use App\Models\SolicitudDemo;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T188: la versión de la política sube a 2026-11 y la página la amplía con la demo.
// Condición del usuario: el cambio de versión no obliga a aceptar de nuevo ni bloquea a nadie.

test('la versión vigente de la política es 2026-11', function () {
    expect(config('municas.politica_privacidad_version'))->toBe('2026-11');
});

test('un postulante con la versión anterior entra, ve su perfil y edita su formación sin aceptar de nuevo', function () {
    $postulante = crearPostulante(datos: ['politica_version' => '2026-10']);
    $formacion = FormacionAcademica::factory()->for($postulante)->create(['carrera' => 'Contabilidad']);

    $this->post(route('login.store'), ['email' => $postulante->user->email, 'password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('postulante.perfil.show'));

    $this->get(route('postulante.perfil.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('postulante/perfil/index'));

    $this->put(route('postulante.formaciones.update', $formacion), [
        'nivel' => 'universitario',
        'institucion' => 'Universidad Nacional San Cristobal de Huamanga',
        'carrera' => 'Economía',
        'fecha_obtencion' => '2020-12-15',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($formacion->fresh()->carrera)->toBe('Economía')
        ->and($postulante->fresh()->politica_version)->toBe('2026-10')
        ->and(Gate::forUser($postulante->user)->allows('postular'))->toBeTrue();
});

test('RRHH y el Súper Admin no se ven afectados por el cambio de versión', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($rrhh)->get(route('dashboard'))->assertOk();
    $this->actingAs($superAdmin)->get(route('admin.planes.index'))->assertOk();
});

test('una solicitud de demo nueva guarda la versión 2026-11', function () {
    $this->post(route('demo.store'), datosDeDemo())->assertSessionHasNoErrors();

    expect(SolicitudDemo::query()->sole()->politica_version)->toBe('2026-11');
});

test('la página de la política muestra la versión 2026-11 y los datos de la demo con su plazo y el correo de contacto', function () {
    config()->set('municas.correo_contacto', 'contacto@municas.pe');

    $this->get(route('politica-privacidad'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('legal/politica-privacidad')
            ->where('version', '2026-11')
            ->where('conservacion_meses', 12)
            ->where('correo_contacto', 'contacto@municas.pe')
        );
});
