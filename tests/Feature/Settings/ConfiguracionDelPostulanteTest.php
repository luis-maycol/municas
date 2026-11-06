<?php

use Inertia\Testing\AssertableInertia as Assert;

/*
 * La configuración de la cuenta (settings/*) elige su layout en el cliente según
 * `auth.user.rol` (resources/js/lib/layout-de-pagina.ts, probado con Vitest): el postulante
 * la ve en su área, sin el menú lateral del panel. Aquí se comprueba el dato del servidor.
 */

test('el postulante abre «Contraseña y seguridad» con su rol compartido para elegir su layout', function () {
    $this->actingAs(crearPostulante()->user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('settings/security')
            ->where('auth.user.rol', 'postulante')
            ->where('municipalidadSlug', null)
        );
});

test('las demás rutas de configuración llevan al postulante a «Mi perfil», nunca al panel', function () {
    $postulante = crearPostulante()->user;

    $this->actingAs($postulante)->get(route('profile.edit'))->assertRedirect(route('postulante.perfil.show'));
    $this->actingAs($postulante)->get('/settings')->assertRedirect('/settings/profile');
});

test('el personal abre la misma configuración con su rol de panel', function () {
    $this->actingAs(superAdminConDobleFactor())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('settings/security')
            ->where('auth.user.rol', 'super_admin')
        );
});

test('el enlace «Contraseña y seguridad» del postulante se marca activo en la configuración', function () {
    $layout = file_get_contents(resource_path('js/layouts/postulante-layout.tsx'));

    expect($layout)->toContain("isCurrentOrParentUrl('/settings')")
        ->and($layout)->toContain('enSeguridad && CLASE_ENLACE_ACTIVO');
});
