<?php

use App\Models\Municipalidad;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated staff can visit the dashboard', function () {
    $user = crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create())->conDobleFactor());
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});
