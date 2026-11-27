<?php

use App\Models\SolicitudDemo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T230: confiar en los rangos de Cloudflare con trustProxies (FR-007, R-48).

const IP_DE_CLOUDFLARE = '173.245.48.10';

const IP_DE_CLOUDFLARE_V6 = '2400:cb00::10';

const IP_AJENA_A_CLOUDFLARE = '198.51.100.7';

beforeEach(function () {
    // Ruta de sonda con «_»: un solo segmento con forma de identificador lo tomaría /{municipalidad}.
    Route::get('/_prueba-proxy', fn (Request $request): array => [
        'ip' => $request->ip(),
        'https' => $request->isSecure(),
        'url' => url('/destino'),
    ]);
});

/**
 * Pide la ruta de prueba como si llegara desde `$origen` con las cabeceras indicadas.
 *
 * @param  array<string, string>  $cabeceras
 */
function pedirDesde(string $origen, array $cabeceras): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $origen])
        ->withHeaders($cabeceras)
        ->getJson('/_prueba-proxy');
}

/**
 * Envía una solicitud de demo como un visitante detrás de Cloudflare.
 */
function enviarDemoDetrasDeCloudflare(string $visitante, string $correo): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => IP_DE_CLOUDFLARE])
        ->withHeaders(['X-Forwarded-For' => $visitante])
        ->post(route('demo.store'), datosDeDemo(['correo' => $correo]));
}

test('desde un rango de Cloudflare la IP es la última de X-Forwarded-For que no es de Cloudflare', function () {
    $respuesta = pedirDesde(IP_DE_CLOUDFLARE, ['X-Forwarded-For' => '1.1.1.1, 203.0.113.9']);

    $respuesta->assertOk()->assertJsonPath('ip', '203.0.113.9');
});

test('también confía en los rangos IPv6 de Cloudflare', function () {
    $respuesta = pedirDesde(IP_DE_CLOUDFLARE_V6, ['X-Forwarded-For' => '203.0.113.9']);

    $respuesta->assertOk()->assertJsonPath('ip', '203.0.113.9');
});

test('fuera de los rangos de Cloudflare ignora X-Forwarded-For', function () {
    $respuesta = pedirDesde(IP_AJENA_A_CLOUDFLARE, ['X-Forwarded-For' => '203.0.113.9']);

    $respuesta->assertOk()->assertJsonPath('ip', IP_AJENA_A_CLOUDFLARE);
});

test('desde Cloudflare respeta X-Forwarded-Proto https', function () {
    $respuesta = pedirDesde(IP_DE_CLOUDFLARE, ['X-Forwarded-Proto' => 'https']);

    $respuesta->assertOk()->assertJsonPath('https', true);
});

test('fuera de los rangos de Cloudflare ignora X-Forwarded-Proto', function () {
    $respuesta = pedirDesde(IP_AJENA_A_CLOUDFLARE, ['X-Forwarded-Proto' => 'https']);

    $respuesta->assertOk()->assertJsonPath('https', false);
});

test('X-Forwarded-Host no altera las URL generadas, aunque venga de Cloudflare', function () {
    $respuesta = pedirDesde(IP_DE_CLOUDFLARE, ['X-Forwarded-Host' => 'atacante.test']);

    $respuesta->assertOk();
    expect(parse_url((string) $respuesta->json('url'), PHP_URL_HOST))->toBe('localhost');
});

test('dos visitantes detrás de Cloudflare no comparten el límite de demos por IP', function () {
    foreach (range(1, 3) as $envio) {
        enviarDemoDetrasDeCloudflare('203.0.113.9', "persona{$envio}@muni.gob.pe")->assertRedirect(route('home'));
    }

    enviarDemoDetrasDeCloudflare('203.0.113.9', 'persona4@muni.gob.pe')->assertTooManyRequests();
    enviarDemoDetrasDeCloudflare('203.0.113.50', 'otra@muni.gob.pe')->assertRedirect(route('home'));

    expect(SolicitudDemo::query()->count())->toBe(4);
});

/**
 * Intento de login como lo reenvía Cloudflare: desde uno de sus rangos, con la IP del
 * visitante en CF-Connecting-IP y en X-Forwarded-For.
 */
function loginDetrasDeCloudflare(string $visitante, string $correo, string $clave = 'clave-incorrecta'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => IP_DE_CLOUDFLARE])
        ->withHeaders(['CF-Connecting-IP' => $visitante, 'X-Forwarded-For' => $visitante])
        ->postJson(route('login.store'), ['email' => $correo, 'password' => $clave]);
}

test('el visitante que agota los intentos de login queda limitado y otro detrás de Cloudflare no', function () {
    $correo = crearPostulante()->user->email;

    foreach (range(1, 5) as $intento) {
        loginDetrasDeCloudflare('203.0.113.9', $correo)->assertUnprocessable();
    }

    loginDetrasDeCloudflare('203.0.113.9', $correo, 'password')->assertTooManyRequests();
    $this->assertGuest();

    loginDetrasDeCloudflare('203.0.113.50', $correo, 'password')->assertOk();
    $this->assertAuthenticated();
});

test('fuera de Cloudflare, cambiar X-Forwarded-For en cada intento no evita el límite de login', function () {
    $correo = crearPostulante()->user->email;

    foreach (range(1, 5) as $intento) {
        test()->withServerVariables(['REMOTE_ADDR' => IP_AJENA_A_CLOUDFLARE])
            ->withHeaders(['X-Forwarded-For' => "203.0.113.{$intento}", 'CF-Connecting-IP' => "203.0.113.{$intento}"])
            ->postJson(route('login.store'), ['email' => $correo, 'password' => 'clave-incorrecta'])
            ->assertUnprocessable();
    }

    test()->withServerVariables(['REMOTE_ADDR' => IP_AJENA_A_CLOUDFLARE])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.99', 'CF-Connecting-IP' => '203.0.113.99'])
        ->postJson(route('login.store'), ['email' => $correo, 'password' => 'password'])
        ->assertTooManyRequests();
    $this->assertGuest();
});
