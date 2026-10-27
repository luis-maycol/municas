<?php

use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Hallazgo de la verificación manual de US4: sin verificar, el postulante iba a /dashboard
 * (que exige `verified`) y quedaba atrapado en /email/verify. Su inicio es su perfil (FR-012).
 */
beforeEach(function () {
    Notification::fake();
});

test('recorrido completo: registro → inicio de sesión sin verificar → llega al perfil con el aviso', function () {
    $this->post(route('register.store'), datosDeRegistro())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('postulante.perfil.show'));

    $this->post(route('logout'));
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => 'maria.quispe@correo.pe', 'password' => 'clave-segura-2026'])
        ->assertRedirect(route('postulante.perfil.show'));

    $this->get(route('postulante.perfil.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('postulante/perfil/index')
            ->where('contacto.email', 'maria.quispe@correo.pe')
            ->where('contacto.email_verificado', false));

    $cuenta = consultarSinAislamiento(fn (): User => User::query()->where('email', 'maria.quispe@correo.pe')->firstOrFail());
    expect(Gate::forUser($cuenta)->allows('postular'))->toBeFalse();
});

test('el /dashboard lleva al postulante a su perfil, verificado o no', function () {
    $sinVerificar = crearPostulante(User::factory()->unverified())->user;
    $verificado = crearPostulante()->user;

    $this->actingAs($sinVerificar)->get(route('dashboard'))->assertRedirect(route('postulante.perfil.show'));
    $this->actingAs($verificado)->get(route('dashboard'))->assertRedirect(route('postulante.perfil.show'));
});

test('al verificar el correo el postulante vuelve a su perfil', function () {
    $cuenta = crearPostulante(User::factory()->unverified())->user;
    $enlace = (string) (new VerifyEmail)->toMail($cuenta)->actionUrl;

    $this->actingAs($cuenta)->get($enlace)->assertRedirect(route('postulante.perfil.show'));

    expect($cuenta->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('el reenvío del enlace desde el perfil vuelve al perfil con la confirmación', function () {
    $cuenta = crearPostulante(User::factory()->unverified())->user;

    $this->actingAs($cuenta)
        ->from(route('postulante.perfil.show'))
        ->post(route('verification.send'))
        ->assertRedirect(route('postulante.perfil.show'));

    $this->actingAs($cuenta)->get(route('postulante.perfil.show'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('estadoVerificacion', 'verification-link-sent'));
    Notification::assertSentTo($cuenta, VerifyEmail::class);
});

test('el personal y el Súper Admin siguen yendo a /dashboard al iniciar sesión', function () {
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create()));
    $superAdmin = crearUsuarioGlobal(User::factory()->superAdmin());

    $this->post(route('login.store'), ['email' => $rrhh->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
    $this->post(route('logout'));

    $this->post(route('login.store'), ['email' => $superAdmin->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));
});
