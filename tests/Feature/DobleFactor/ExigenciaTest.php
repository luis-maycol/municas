<?php

use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Models\Municipalidad;
use App\Models\User;
use Database\Factories\UserFactory;

/**
 * Personal municipal y Súper Admin, con la ruta propia de su rol. El evaluador aún no tiene
 * rutas propias (llegan con la feature de evaluación): su ruta es /dashboard.
 */
dataset('personal', [
    'RRHH' => [
        fn (Municipalidad $municipalidad): UserFactory => User::factory()->rrhh($municipalidad),
        fn (Municipalidad $municipalidad): string => route('rrhh.usuarios.index', $municipalidad),
    ],
    'evaluador' => [
        fn (Municipalidad $municipalidad): UserFactory => User::factory()->evaluador($municipalidad),
        fn (Municipalidad $municipalidad): string => route('dashboard'),
    ],
    'Súper Admin' => [
        fn (Municipalidad $municipalidad): UserFactory => User::factory()->superAdmin(),
        fn (Municipalidad $municipalidad): string => route('admin.municipalidades.index'),
    ],
]);

dataset('cuentas_de_personal', [
    'RRHH' => fn (Municipalidad $municipalidad): UserFactory => User::factory()->rrhh($municipalidad),
    'evaluador' => fn (Municipalidad $municipalidad): UserFactory => User::factory()->evaluador($municipalidad),
    'Súper Admin' => fn (Municipalidad $municipalidad): UserFactory => User::factory()->superAdmin(),
]);

test('el personal sin doble factor es llevado a configurarlo desde su ruta, /dashboard y /settings/profile', function (Closure $cuenta, Closure $rutaDelRol) {
    $municipalidad = Municipalidad::factory()->create();
    $usuario = crearUsuarioGlobal($cuenta($municipalidad));

    foreach ([$rutaDelRol($municipalidad), route('dashboard'), route('profile.edit')] as $ruta) {
        $this->actingAs($usuario)->get($ruta)->assertRedirect(route('security.edit'));
    }
})->with('personal');

test('el personal sin doble factor puede abrir la configuración tras confirmar su contraseña y activarlo', function (Closure $cuenta) {
    $usuario = crearUsuarioGlobal($cuenta(Municipalidad::factory()->create()));

    $this->actingAs($usuario)->get(route('security.edit'))->assertRedirect(route('password.confirm'));
    $this->actingAs($usuario)->get(route('password.confirm'))->assertOk();
    $this->actingAs($usuario)->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertSessionHasNoErrors();

    $this->actingAs($usuario)->get(route('security.edit'))->assertOk();
    $this->actingAs($usuario)->post(route('two-factor.enable'))->assertSessionHasNoErrors();

    expect(consultarSinAislamiento(fn (): User => User::query()->findOrFail($usuario->id))->two_factor_secret)->not->toBeNull();
})->with('cuentas_de_personal');

test('el personal sin doble factor puede verificar su correo', function (Closure $cuenta) {
    $usuario = crearUsuarioGlobal($cuenta(Municipalidad::factory()->create())->unverified());

    $this->actingAs($usuario)->get(route('verification.notice'))->assertOk();
    $this->actingAs($usuario)->post(route('verification.send'))
        ->assertRedirect()
        ->assertSessionMissing('errors');

    $this->actingAs($usuario)->get(route('verification.notice'))->assertOk();
})->with('cuentas_de_personal');

test('el personal sin doble factor puede cerrar sesión', function (Closure $cuenta) {
    $usuario = crearUsuarioGlobal($cuenta(Municipalidad::factory()->create()));

    $this->actingAs($usuario)->post(route('logout'))->assertRedirect();

    $this->assertGuest();
})->with('cuentas_de_personal');

test('el personal con doble factor ingresa el código tras la contraseña y el desafío completa el ingreso', function (Closure $cuenta) {
    $this->withoutExceptionHandling([ContextoDeTenantNoDefinidoException::class]);
    $usuario = crearUsuarioGlobal($cuenta(Municipalidad::factory()->create())->conDobleFactor());

    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->assertGuest();

    $this->get(route('two-factor.login'))->assertOk();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($usuario);
})->with('cuentas_de_personal');

test('el postulante sin doble factor inicia sesión y accede normalmente', function () {
    $postulante = crearPostulante();

    $this->post(route('login.store'), ['email' => $postulante->user->email, 'password' => 'password'])
        ->assertRedirect(route('postulante.perfil.show'));

    $this->assertAuthenticatedAs($postulante->user);
    $this->get(route('postulante.perfil.show'))->assertOk();
    $this->get(route('profile.edit'))->assertRedirect(route('postulante.perfil.show'));
});
