<?php

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;

/**
 * @return TestResponse<JsonResponse>
 */
function intentoDeLogin(object $prueba, string $correo, string $clave = 'clave-incorrecta', string $ip = '127.0.0.1'): TestResponse
{
    return $prueba->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson(route('login.store'), ['email' => $correo, 'password' => $clave]);
}

/**
 * Falla el login `$fallos` veces sin superar 5 por minuto: viaja 61 segundos cada 5 intentos.
 */
function fallarLogin(object $prueba, string $correo, int $fallos, string $ip = '127.0.0.1'): void
{
    foreach (range(1, $fallos) as $intento) {
        intentoDeLogin($prueba, $correo, ip: $ip)->assertUnprocessable();

        if ($intento % 5 === 0) {
            $prueba->travel(61)->seconds();
        }
    }
}

/**
 * Deja al usuario en el desafío de 2FA: Fortify guarda `login.id` en la sesión.
 */
function iniciarDesafio(object $prueba, User $usuario): void
{
    $prueba->flushSession();
    $prueba->postJson(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
        ->assertOk()
        ->assertJson(['two_factor' => true]);
}

/**
 * @return TestResponse<JsonResponse>
 */
function codigoIncorrecto(object $prueba): TestResponse
{
    return $prueba->postJson(route('two-factor.login.store'), ['recovery_code' => 'codigo-invalido']);
}

test('el 6.º intento de login en un minuto responde 429 con el tiempo de espera en español', function () {
    $correo = crearPostulante()->user->email;

    foreach (range(1, 5) as $intento) {
        intentoDeLogin($this, $correo)->assertUnprocessable();
    }

    $respuesta = intentoDeLogin($this, $correo, 'password')->assertTooManyRequests();
    $espera = (int) $respuesta->headers->get('Retry-After');

    expect($espera)->toBeGreaterThan(0)->toBeLessThanOrEqual(60)
        ->and($respuesta->json('message'))->toContain('Demasiados intentos')->toContain("{$espera} segundos");
    $this->assertGuest();
});

test('10 fallos consecutivos con la misma clave correo|IP bloquean 15 minutos aunque pase el minuto', function () {
    $correo = crearPostulante()->user->email;

    fallarLogin($this, $correo, 10);

    $respuesta = intentoDeLogin($this, $correo, 'password')->assertTooManyRequests();

    expect((int) $respuesta->headers->get('Retry-After'))->toBeGreaterThan(60)->toBeLessThanOrEqual(15 * 60)
        ->and($respuesta->json('message'))->toContain('minutos');
    $this->assertGuest();

    $this->travel(13)->minutes();
    intentoDeLogin($this, $correo, 'password')->assertTooManyRequests();

    $this->travel(2)->minutes();
    intentoDeLogin($this, $correo, 'password');
    $this->assertAuthenticated();
});

test('un acceso exitoso reinicia el contador de fallos consecutivos', function () {
    $correo = crearPostulante()->user->email;

    fallarLogin($this, $correo, 9);
    $this->travel(61)->seconds();
    intentoDeLogin($this, $correo, 'password');
    $this->assertAuthenticated();
    $this->post(route('logout'));
    $this->travel(61)->seconds();

    fallarLogin($this, $correo, 9);
    $this->travel(61)->seconds();
    intentoDeLogin($this, $correo, 'password');

    $this->assertAuthenticated();
});

test('el bloqueo no afecta a otra IP ni a otro correo', function () {
    $correo = crearPostulante()->user->email;
    $otroCorreo = crearPostulante()->user->email;

    fallarLogin($this, $correo, 10);
    intentoDeLogin($this, $correo, 'password')->assertTooManyRequests();

    intentoDeLogin($this, $correo, 'password', '10.0.0.2');
    $this->assertAuthenticated();
    $this->post(route('logout'));

    intentoDeLogin($this, $otroCorreo, 'password');
    $this->assertAuthenticated();
});

test('el 6.º código de 2FA en un minuto responde 429 con la clave login.id|IP de la sesión', function () {
    $usuario = superAdminConDobleFactor();
    iniciarDesafio($this, $usuario);

    foreach (range(1, 5) as $intento) {
        codigoIncorrecto($this)->assertUnprocessable();
    }

    $respuesta = codigoIncorrecto($this)->assertTooManyRequests();

    expect($respuesta->json('message'))->toContain('Demasiados intentos')
        ->toContain($respuesta->headers->get('Retry-After').' segundos');
});

test('otro usuario en proceso de login desde la misma IP no comparte el límite del desafío', function () {
    $usuario = superAdminConDobleFactor();
    $otro = superAdminConDobleFactor();
    iniciarDesafio($this, $usuario);

    foreach (range(1, 5) as $intento) {
        codigoIncorrecto($this)->assertUnprocessable();
    }

    iniciarDesafio($this, $otro);

    codigoIncorrecto($this)->assertUnprocessable();
});

test('10 códigos de 2FA fallidos seguidos bloquean el desafío 15 minutos', function () {
    $usuario = superAdminConDobleFactor();
    iniciarDesafio($this, $usuario);

    foreach (range(1, 10) as $intento) {
        codigoIncorrecto($this)->assertUnprocessable();

        if ($intento % 5 === 0) {
            $this->travel(61)->seconds();
        }
    }

    $respuesta = $this->postJson(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertTooManyRequests();

    expect((int) $respuesta->headers->get('Retry-After'))->toBeGreaterThan(60)
        ->and($respuesta->json('message'))->toContain('minutos');
    $this->assertGuest();

    $this->travel(16)->minutes();
    iniciarDesafio($this, $usuario);
    $this->postJson(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1']);
    $this->assertAuthenticatedAs($usuario);
});

test('en el formulario de Inertia el aviso de espera se muestra en el campo del correo', function () {
    $correo = crearPostulante()->user->email;

    foreach (range(1, 5) as $intento) {
        intentoDeLogin($this, $correo)->assertUnprocessable();
    }

    $this->withHeader('X-Inertia', 'true')
        ->post(route('login.store'), ['email' => $correo, 'password' => 'password'])
        ->assertRedirect()
        ->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toContain('Demasiados intentos')->toContain('segundos');
    $this->assertGuest();
});
