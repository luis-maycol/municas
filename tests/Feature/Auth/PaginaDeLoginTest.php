<?php

use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * El rediseño del inicio de sesión (US6, FR-037) solo cambia la presentación: la página
 * Inertia, sus props y el formulario que envía a Fortify siguen iguales.
 */
test('la página de inicio de sesión recibe los mismos props que antes del rediseño', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('auth/login')
            ->where('canResetPassword', true)
            ->where('status', null)
            ->missing('canRegister'));
});

test('el aviso de estado de la sesión sigue llegando a la página de inicio de sesión', function () {
    $this->withSession(['status' => 'Contraseña restablecida.'])
        ->get(route('login'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('auth/login')
            ->where('status', 'Contraseña restablecida.'));
});

test('el formulario de inicio de sesión conserva campos, acción, llave de acceso, enlaces y textos', function () {
    $login = File::get(resource_path('js/pages/auth/login.tsx'));

    expect($login)
        ->toContain('store.form()')
        ->toContain('name="email"')
        ->toContain('name="password"')
        ->toContain('name="remember"')
        ->toContain('autoComplete="email"')
        ->toContain('autoComplete="current-password"')
        ->toContain('<PasskeyVerify')
        ->toContain('href={request()}')
        ->toContain('href={register()}')
        ->toContain('Olvidé mi contraseña')
        ->toContain('Recordarme')
        ->toContain('¿Sin cuenta de postulante?')
        ->toContain('Crear cuenta')
        ->toContain('<InputError message={errors.email} />')
        ->toContain('<InputError message={errors.password} />');
});
