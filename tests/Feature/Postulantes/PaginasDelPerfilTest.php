<?php

use App\Models\CambioCorreo;
use App\Models\ExperienciaLaboral;
use App\Models\FormacionAcademica;
use App\Models\SolicitudCorreccionIdentidad;
use App\Services\RelojDeBaseDeDatos;
use Inertia\Testing\AssertableInertia;

test('el perfil muestra la identidad, el correo pendiente y las correcciones en revisión', function () {
    $postulante = crearPostulante();
    CambioCorreo::factory()->for($postulante->user)->create([
        'email_nuevo' => 'nuevo@correo.pe',
        'vence_en' => app(RelojDeBaseDeDatos::class)->ahora()->addHour(),
    ]);
    SolicitudCorreccionIdentidad::factory()->for($postulante)->create(['campo' => 'nombres']);

    $this->actingAs($postulante->user)->get('/postulante/perfil')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('postulante/perfil/index')
            ->where('identidad.dni', $postulante->dni)
            ->where('contacto.email_pendiente', 'nuevo@correo.pe')
            ->has('correccionesPendientes', 1)
            ->where('eliminacionPendiente', false));
});

test('las páginas de formación y experiencia existen y reciben el tope', function () {
    $postulante = crearPostulante();
    $formacion = FormacionAcademica::factory()->for($postulante)->create();
    $experiencia = ExperienciaLaboral::factory()->for($postulante)->create();
    $this->actingAs($postulante->user);

    $this->get('/postulante/formaciones/create')->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('postulante/formacion/create')->where('registradas', 1)->where('tope', 20));
    $this->get("/postulante/formaciones/{$formacion->id}/edit")->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('postulante/formacion/edit')->where('formacion.id', $formacion->id));
    $this->get('/postulante/experiencias/create')->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('postulante/experiencia/create')->where('registradas', 1)->where('tope', 30));
    $this->get("/postulante/experiencias/{$experiencia->id}/edit")->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('postulante/experiencia/edit')->where('experiencia.id', $experiencia->id));
});
