<?php

use App\Enums\Rol;
use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Models\Municipalidad;
use App\Models\Postulante;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Cuentas con ese correo, leídas sin aislamiento como después de la petición.
 */
function cuentasRegistradasConCorreo(string $email): int
{
    return consultarSinAislamiento(fn (): int => User::query()->where('email', $email)->count());
}

function cuentaRegistrada(string $email): User
{
    return consultarSinAislamiento(fn (): User => User::query()->where('email', $email)->firstOrFail());
}

beforeEach(function () {
    Notification::fake();
});

test('crea una cuenta de postulante global con su Postulante y envía la verificación de correo', function () {
    $this->post(route('register.store'), datosDeRegistro())->assertSessionHasNoErrors();

    $cuenta = cuentaRegistrada('maria.quispe@correo.pe');
    $postulante = Postulante::query()->where('user_id', $cuenta->id)->firstOrFail();

    expect($cuenta->rol)->toBe(Rol::Postulante)
        ->and($cuenta->tenant_id)->toBeNull()
        ->and($cuenta->email_verified_at)->toBeNull()
        ->and($postulante->dni)->toBe('45678912')
        ->and($postulante->celular)->toBe('987654321');
    $this->assertAuthenticatedAs($cuenta);
    Notification::assertSentTo($cuenta, VerifyEmail::class);
});

test('crea User y Postulante en una sola transacción: si falla el Postulante no queda la cuenta', function () {
    Postulante::creating(fn () => throw new RuntimeException('falla simulada'));

    $this->post(route('register.store'), datosDeRegistro());

    expect(cuentasRegistradasConCorreo('maria.quispe@correo.pe'))->toBe(0)
        ->and(Postulante::query()->count())->toBe(0);
});

test('normaliza el correo (minúsculas, sin espacios) y los nombres (sin espacios sobrantes) antes de validar', function () {
    $this->post(route('register.store'), datosDeRegistro([
        'email' => '  Maria.Quispe@CORREO.pe ',
        'nombres' => '  María   Quispe  Huamán ',
    ]))->assertSessionHasNoErrors();

    $cuenta = cuentaRegistrada('maria.quispe@correo.pe');

    expect(Postulante::query()->where('user_id', $cuenta->id)->value('nombres'))->toBe('María Quispe Huamán');
});

test('un correo ya usado con otra capitalización se rechaza tras normalizarlo', function () {
    crearPostulante(User::factory()->state(['email' => 'maria.quispe@correo.pe']), ['dni' => '11111111']);

    $this->postJson(route('register.store'), datosDeRegistro(['email' => ' MARIA.QUISPE@correo.pe']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(cuentasRegistradasConCorreo('maria.quispe@correo.pe'))->toBe(1);
});

test('un DNI ya registrado se rechaza con 422 y un mensaje claro en el campo dni', function () {
    crearPostulante(datos: ['dni' => '45678912']);

    $respuesta = $this->postJson(route('register.store'), datosDeRegistro())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('dni');

    expect($respuesta->json('errors.dni.0'))->toContain('DNI')
        ->and(cuentasRegistradasConCorreo('maria.quispe@correo.pe'))->toBe(0);
});

test('un dato inválido responde 422 indicando el campo y el motivo', function (Closure $cambios, string $campo, string $motivo) {
    $respuesta = $this->postJson(route('register.store'), datosDeRegistro($cambios()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect($respuesta->json("errors.{$campo}.0"))->toContain($motivo)
        ->and(cuentasRegistradasConCorreo('maria.quispe@correo.pe'))->toBe(0);
})->with([
    'DNI de 7 dígitos' => [fn (): array => ['dni' => '4567891'], 'dni', '8 dígitos'],
    'celular que no empieza con 9' => [fn (): array => ['celular' => '887654321'], 'celular', '9'],
    'menor de 18 años' => [
        fn (): array => ['fecha_nacimiento' => app(RelojDeBaseDeDatos::class)->ahora()->subYears(18)->addDays(2)->toDateString()],
        'fecha_nacimiento',
        '18',
    ],
    'mayor de 100 años' => [
        fn (): array => ['fecha_nacimiento' => app(RelojDeBaseDeDatos::class)->ahora()->subYears(101)->subDays(2)->toDateString()],
        'fecha_nacimiento',
        '100',
    ],
    'contraseña de 11 caracteres' => [
        fn (): array => ['password' => 'clave-de-11', 'password_confirmation' => 'clave-de-11'],
        'password',
        '12',
    ],
]);

test('sin aceptar la política de privacidad no crea la cuenta', function (array $cambios) {
    $this->postJson(route('register.store'), [...datosDeRegistro(), ...$cambios])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('acepta_politica');

    expect(cuentasRegistradasConCorreo('maria.quispe@correo.pe'))->toBe(0)
        ->and(Postulante::query()->count())->toBe(0);
})->with([
    'sin el campo' => [['acepta_politica' => null]],
    'rechazada' => [['acepta_politica' => '0']],
]);

test('con la política aceptada guarda la fecha en UTC con la hora de la BD y la versión vigente', function () {
    $antes = app(RelojDeBaseDeDatos::class)->ahora();
    $this->post(route('register.store'), datosDeRegistro())->assertSessionHasNoErrors();
    $despues = app(RelojDeBaseDeDatos::class)->ahora();

    $postulante = Postulante::query()->where('user_id', cuentaRegistrada('maria.quispe@correo.pe')->id)->firstOrFail();

    expect($postulante->politica_version)->toBe(config('municas.politica_privacidad_version'))
        ->and($postulante->politica_aceptada_en->timezoneName)->toBe('UTC')
        ->and($postulante->politica_aceptada_en->betweenIncluded($antes, $despues))->toBeTrue();
});

test('el correo de una cuenta de personal no puede usarse para registrarse como postulante', function () {
    $municipalidad = Municipalidad::factory()->create();
    crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->state(['email' => 'maria.quispe@correo.pe']));

    $this->postJson(route('register.store'), datosDeRegistro())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect(cuentasRegistradasConCorreo('maria.quispe@correo.pe'))->toBe(1)
        ->and(Postulante::query()->count())->toBe(0);
});

test('enviar rol o tenant_id no tiene efecto: la cuenta es siempre de postulante y global', function () {
    $municipalidad = Municipalidad::factory()->create();

    $this->post(route('register.store'), datosDeRegistro([
        'rol' => 'super_admin',
        'tenant_id' => $municipalidad->id,
    ]))->assertSessionHasNoErrors();

    $cuenta = cuentaRegistrada('maria.quispe@correo.pe');

    expect($cuenta->rol)->toBe(Rol::Postulante)
        ->and($cuenta->tenant_id)->toBeNull();
});

test('el registro sin municipalidad actual no lanza ContextoDeTenantNoDefinidoException', function () {
    $this->withoutExceptionHandling();

    $this->post(route('register.store'), datosDeRegistro())->assertRedirect();

    expect(cuentaRegistrada('maria.quispe@correo.pe')->tenant_id)->toBeNull();
});

test('fuera de su lista cerrada de rutas ContextoGlobal no activa el contexto global y User falla cerrado', function () {
    Route::middleware('web')->post('prueba-fuera-de-la-lista', fn (): int => User::query()->count())->name('prueba.fuera-de-la-lista');
    $this->withoutExceptionHandling();

    expect(fn () => $this->post('/prueba-fuera-de-la-lista'))->toThrow(ContextoDeTenantNoDefinidoException::class);
});

test('la política de privacidad es pública y muestra su versión vigente', function () {
    $this->assertGuest();

    $this->get(route('politica-privacidad'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('legal/politica-privacidad')
            ->where('version', config('municas.politica_privacidad_version')));
});

test('la pantalla de registro ofrece la versión vigente de la política que se acepta', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('auth/register')
            ->where('politicaVersion', config('municas.politica_privacidad_version')));
});
