<?php

use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), datosDeRegistro());

    $response->assertSessionHasNoErrors();
    $this->assertAuthenticated();
    // El registro público solo crea postulantes: su inicio es su perfil.
    $response->assertRedirect(route('postulante.perfil.show'));
});
