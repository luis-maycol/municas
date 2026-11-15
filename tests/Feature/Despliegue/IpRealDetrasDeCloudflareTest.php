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
    Route::get('/prueba-proxy', fn (Request $request): array => [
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
        ->getJson('/prueba-proxy');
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
