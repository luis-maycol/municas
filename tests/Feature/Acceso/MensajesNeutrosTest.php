<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

const MENSAJE_NEUTRO_DE_RESTABLECIMIENTO = 'Si el correo está registrado, llegarán a esa dirección las instrucciones';

beforeEach(function () {
    Notification::fake();
});

test('restablecer la contraseña responde igual exista o no el correo', function () {
    crearPostulante(User::factory()->state(['email' => 'existe@correo.pe']));

    $existente = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'existe@correo.pe']);
    $inexistente = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'no-existe@correo.pe']);

    expect($inexistente->getStatusCode())->toBe($existente->getStatusCode())
        ->and($inexistente->headers->get('Location'))->toBe($existente->headers->get('Location'));
    $existente->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $estado): bool => str_contains($estado, MENSAJE_NEUTRO_DE_RESTABLECIMIENTO));
    $inexistente->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $estado): bool => str_contains($estado, MENSAJE_NEUTRO_DE_RESTABLECIMIENTO));
});

test('restablecer la contraseña muestra la misma vista con el mensaje neutro', function (string $email) {
    crearPostulante(User::factory()->state(['email' => 'existe@correo.pe']));

    $this->from(route('password.request'))->followingRedirects()
        ->post(route('password.email'), ['email' => $email])
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->component('auth/forgot-password')
            ->where('status', fn (string $estado): bool => str_contains($estado, MENSAJE_NEUTRO_DE_RESTABLECIMIENTO)));
})->with(['existe@correo.pe', 'no-existe@correo.pe']);

test('el inicio de sesión fallido usa el mismo mensaje genérico exista o no el correo', function () {
    crearPostulante(User::factory()->state(['email' => 'existe@correo.pe']));

    $conCorreoExistente = $this->post(route('login.store'), ['email' => 'existe@correo.pe', 'password' => 'incorrecta-123']);
    $conCorreoInexistente = $this->post(route('login.store'), ['email' => 'no-existe@correo.pe', 'password' => 'incorrecta-123']);

    $conCorreoExistente->assertSessionHasErrors(['email' => __('auth.failed')]);
    $conCorreoInexistente->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
});

test('el registro duplicado dentro del límite informa el campo repetido', function () {
    crearPostulante(User::factory()->state(['email' => 'maria.quispe@correo.pe']), ['dni' => '11111111']);

    $this->postJson(route('register.store'), datosDeRegistro())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

test('el 6.º intento de registro en un minuto con la misma clave correo|IP responde 429 sin informar duplicados', function () {
    crearPostulante(User::factory()->state(['email' => 'maria.quispe@correo.pe']), ['dni' => '45678912']);

    foreach (range(1, 5) as $intento) {
        $this->postJson(route('register.store'), datosDeRegistro())->assertUnprocessable();
    }

    $respuesta = $this->postJson(route('register.store'), datosDeRegistro())->assertTooManyRequests();

    expect($respuesta->json('errors'))->toBeNull()
        ->and($respuesta->getContent())->not->toContain('dni')->not->toContain('DNI')->not->toContain('en uso')->not->toContain('registrado');
});

test('otro correo desde la misma IP no comparte el límite del registro', function () {
    foreach (range(1, 5) as $intento) {
        $this->postJson(route('register.store'), datosDeRegistro(['dni' => '1234567']))->assertUnprocessable();
    }

    $this->postJson(route('register.store'), datosDeRegistro(['email' => 'otra.persona@correo.pe', 'dni' => '1234567']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('dni');
});
