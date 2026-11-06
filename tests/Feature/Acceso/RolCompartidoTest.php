<?php

use App\Models\Municipalidad;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('el rol del usuario autenticado llega al frontend para armar la navegación', function () {
    $this->actingAs(superAdminConDobleFactor())
        ->get(route('admin.inicio'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('auth.user.rol', 'super_admin'));

    $this->actingAs(crearPostulante()->user)
        ->get(route('postulante.perfil.show'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('auth.user.rol', 'postulante'));
});

test('el slug de la municipalidad llega solo al personal para armar su enlace de usuarios', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());

    $this->actingAs($rrhh)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('municipalidadSlug', $municipalidad->slug));

    $this->actingAs(crearPostulante()->user)
        ->get(route('postulante.perfil.show'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('municipalidadSlug', null));
});
