<?php

use App\Models\Municipalidad;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T170: LandingController (T166) y la página `landing` (T170).

test('sin sesión la landing no envía destino de panel', function () {
    $this->get(route('home'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('landing')
            ->where('inicio', null)
        );
});

test('con sesión la landing envía el inicio que corresponde al tipo de cuenta', function (Closure $crearCuenta, string $inicio) {
    $this->actingAs($crearCuenta())
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('landing')
            ->where('inicio', $inicio)
        );
})->with([
    'postulante' => [fn () => crearPostulante()->user, 'postulante'],
    'RRHH' => [fn () => crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create())->conDobleFactor()), 'panel'],
    'evaluador' => [fn () => crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create())->conDobleFactor()), 'panel'],
    'Súper Admin' => [fn () => superAdminConDobleFactor(), 'panel'],
]);
