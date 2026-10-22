<?php

use Inertia\Testing\AssertableInertia as Assert;

test('el rol del usuario autenticado llega al frontend para armar la navegación', function () {
    $this->actingAs(superAdminConDobleFactor())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('auth.user.rol', 'super_admin'));

    $this->actingAs(crearUsuarioGlobal())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('auth.user.rol', 'postulante'));
});
