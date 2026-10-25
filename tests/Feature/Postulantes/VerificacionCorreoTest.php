<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function enlaceDeVerificacion(User $cuenta): string
{
    return (string) (new VerifyEmail)->toMail($cuenta)->actionUrl;
}

test('el enlace de verificación vale 60 minutos: a los 61 se rechaza y se ofrece reenviarlo', function () {
    $cuenta = crearPostulante(User::factory()->unverified())->user;
    $enlace = enlaceDeVerificacion($cuenta);

    // La firma del enlace la valida Laravel con el reloj de PHP; no decide un plazo de negocio.
    $this->travel(61)->minutes();

    $this->actingAs($cuenta)->get($enlace)->assertForbidden();

    expect($cuenta->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->actingAs($cuenta)->get(route('verification.notice'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('auth/verify-email'));
});

test('el enlace de verificación dentro de los 60 minutos verifica el correo', function () {
    $cuenta = crearPostulante(User::factory()->unverified())->user;
    $enlace = enlaceDeVerificacion($cuenta);

    $this->travel(59)->minutes();

    $this->actingAs($cuenta)->get($enlace)->assertRedirect();

    expect($cuenta->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('el 7.º reenvío en una hora responde 429 e informa cuánto esperar', function () {
    Notification::fake();
    $cuenta = crearPostulante(User::factory()->unverified())->user;

    foreach (range(1, 6) as $intento) {
        $this->actingAs($cuenta)->post(route('verification.send'))->assertRedirect();
        $this->travel(5)->minutes();
    }

    $respuesta = $this->actingAs($cuenta)->postJson(route('verification.send'))->assertTooManyRequests();

    expect((int) $respuesta->headers->get('Retry-After'))->toBeGreaterThan(60)
        ->and($respuesta->json('message'))->toContain('minutos');
    Notification::assertSentToTimes($cuenta, VerifyEmail::class, 6);
});

test('sin verificar puede iniciar sesión', function () {
    $cuenta = crearPostulante(User::factory()->unverified())->user;

    $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($cuenta);
});

test('sin verificar puede editar su perfil', function () {
    $postulante = crearPostulante(User::factory()->unverified(), ['celular' => '911111111']);

    $this->actingAs($postulante->user)
        ->patch('/postulante/perfil', ['celular' => '922222222'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($postulante->fresh()->celular)->toBe('922222222');
});

test('sin verificar la habilidad postular se niega con instrucciones en español', function () {
    $cuenta = crearPostulante(User::factory()->unverified())->user;

    $respuesta = Gate::forUser($cuenta)->inspect('postular');

    expect($respuesta->allowed())->toBeFalse()
        ->and($respuesta->message())->toContain('verific')->toContain('correo');
});

test('con el correo verificado la habilidad postular se permite', function () {
    $cuenta = crearPostulante()->user;

    expect(Gate::forUser($cuenta)->allows('postular'))->toBeTrue();
});
