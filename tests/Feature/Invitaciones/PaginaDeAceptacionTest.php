<?php

use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Inertia\Testing\AssertableInertia as Assert;

test('el enlace vigente muestra el formulario con el nombre y el correo fijados', function () {
    $municipalidad = Municipalidad::factory()->create();
    app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Invitacion => Invitacion::factory()->create([
            'tenant_id' => $municipalidad->id,
            'rol' => Rol::Rrhh,
            'email' => 'ana@muni.pe',
            'nombre' => 'Ana Quispe',
            'token_hash' => hash('sha256', 'token-de-prueba'),
        ]),
    );

    $this->get(route('invitaciones.show', 'token-de-prueba'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('invitaciones/aceptar')
            ->where('invitacion.email', 'ana@muni.pe')
            ->where('invitacion.nombre', 'Ana Quispe')
            ->where('invitacion.razon_social', $municipalidad->razon_social)
            ->where('invitacion.rol', 'Recursos Humanos')
            ->where('error', null));
});

test('un token desconocido muestra el error neutro y ningún dato', function () {
    $this->get(route('invitaciones.show', 'no-existe'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('invitaciones/aceptar')
            ->where('invitacion', null)
            ->where('error', 'Invitación inválida, usada o vencida.'));
});
