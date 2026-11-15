<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T233: interruptor del registro (T231 a T233; FR-038 a FR-038c, R-55).

/**
 * Evalúa config/municas.php con la variable del registro y el entorno indicados, y devuelve
 * `registro_postulantes_abierto`. Restaura las variables al terminar.
 */
function registroAbiertoCon(?string $valor, string $entorno): bool
{
    $variables = ['MUNICAS_REGISTRO_POSTULANTES' => $valor, 'APP_ENV' => $entorno];
    $anteriores = [];

    foreach ($variables as $nombre => $nuevo) {
        $anteriores[$nombre] = [$_SERVER[$nombre] ?? null, $_ENV[$nombre] ?? null, getenv($nombre)];
        fijarVariable($nombre, $nuevo);
    }

    try {
        $configuracion = require config_path('municas.php');
    } finally {
        foreach ($anteriores as $nombre => [$servidor, $entornoAnterior, $putenv]) {
            fijarVariable($nombre, $servidor ?? $entornoAnterior ?? ($putenv === false ? null : $putenv));
        }
    }

    return $configuracion['registro_postulantes_abierto'];
}

function fijarVariable(string $nombre, ?string $valor): void
{
    if ($valor === null) {
        unset($_SERVER[$nombre], $_ENV[$nombre]);
        putenv($nombre);

        return;
    }

    $_SERVER[$nombre] = $_ENV[$nombre] = $valor;
    putenv("{$nombre}={$valor}");
}

function cerrarRegistro(): void
{
    config(['municas.registro_postulantes_abierto' => false]);
}

beforeEach(function () {
    Notification::fake();
});

test('la variable del registro se resuelve según su valor y el entorno', function (?string $valor, string $entorno, bool $abierto) {
    expect(registroAbiertoCon($valor, $entorno))->toBe($abierto);
})->with([
    'abierto en producción' => ['abierto', 'production', true],
    'cerrado en producción' => ['cerrado', 'production', false],
    'ausente en producción' => [null, 'production', false],
    'no reconocido en producción' => ['si', 'production', false],
    'ausente en local' => [null, 'local', true],
    'ausente en pruebas' => [null, 'testing', true],
    'no reconocido en local' => ['si', 'local', true],
    'cerrado en local' => ['cerrado', 'local', false],
    'ausente en otro entorno' => [null, 'staging', false],
]);

test('con el registro cerrado, la página de registro muestra que abrirá pronto', function () {
    cerrarRegistro();

    $respuesta = $this->get(route('register'));

    $respuesta->assertOk()->assertInertia(fn (Assert $pagina) => $pagina->component('auth/registro-cerrado'));
});

test('con el registro cerrado, el envío redirige a la página de registro con 303 y no crea cuentas', function () {
    cerrarRegistro();

    $respuesta = $this->post(route('register.store'), datosDeRegistro());

    $respuesta->assertStatus(303)->assertRedirect(route('register'));
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('postulantes', 0);
    $this->assertGuest();
});

test('con el registro cerrado, un envío JSON recibe 403 con el aviso y no crea cuentas', function () {
    cerrarRegistro();

    $respuesta = $this->postJson(route('register.store'), datosDeRegistro());

    $respuesta->assertForbidden()->assertExactJson(['message' => 'El registro de postulantes abrirá pronto']);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('postulantes', 0);
});

test('con el registro cerrado, un envío directo con datos inválidos no recibe errores de validación', function () {
    cerrarRegistro();

    $respuesta = $this->post(route('register.store'), ['dni' => '1', 'email' => 'no-es-correo']);

    $respuesta->assertStatus(303)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('users', 0);
});

test('con el registro abierto, el envío crea la cuenta como antes', function () {
    $this->post(route('register.store'), datosDeRegistro())->assertSessionHasNoErrors();

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('postulantes', 1);
});

test('el inicio de sesión indica si el registro está abierto', function (bool $abierto) {
    config(['municas.registro_postulantes_abierto' => $abierto]);

    $respuesta = $this->get(route('login'));

    $respuesta->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->component('auth/login')
        ->where('registroAbierto', $abierto)
        ->missing('canRegister'));
})->with(['abierto' => true, 'cerrado' => false]);

test('con el registro cerrado se puede iniciar sesión', function () {
    cerrarRegistro();
    $usuario = crearUsuarioGlobal(User::factory()->superAdmin());

    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password']);

    $this->assertAuthenticatedAs($usuario);
});

test('la landing no ofrece «Crear cuenta»', function () {
    $archivos = [
        resource_path('js/pages/landing.tsx'),
        ...collect(File::allFiles(resource_path('js/components/landing')))->map->getPathname()->all(),
    ];

    foreach ($archivos as $archivo) {
        expect(File::get($archivo))->not->toContain('Crear cuenta');
    }
});

test('el aviso de datos ficticios aparece solo con el registro abierto en producción', function () {
    $this->app['env'] = 'production';

    $respuesta = $this->get(route('register'));

    $respuesta->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->component('auth/register')
        ->where('avisoDatosFicticios', true));
});

test('fuera de producción el registro abierto no muestra el aviso de datos ficticios', function () {
    $respuesta = $this->get(route('register'));

    $respuesta->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->component('auth/register')
        ->where('avisoDatosFicticios', false));
});
