<?php

use App\Models\SolicitudDemo;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T181: limitador `demo` (T179) y ruta `demo.store` con `throttle:demo` (T181).

/**
 * Envía una solicitud de demo desde la IP indicada.
 *
 * @param  array<string, mixed>  $cambios
 */
function enviarDemoDesde(string $ip, array $cambios = []): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(route('demo.store'), datosDeDemo($cambios));
}

/**
 * El 429 dice en español cuántos minutos esperar.
 */
function esperaEnMinutos(TestResponse $respuesta): void
{
    $respuesta->assertStatus(429);

    expect((string) $respuesta->getContent())->toMatch('/Espera \d+ minutos? /u');
}

test('el cuarto envío en una hora desde la misma IP se rechaza con los minutos de espera', function () {
    foreach (range(1, 3) as $envio) {
        enviarDemoDesde('10.0.0.1', ['correo' => "persona{$envio}@muni.gob.pe"])->assertRedirect(route('home'));
    }

    esperaEnMinutos(enviarDemoDesde('10.0.0.1', ['correo' => 'persona4@muni.gob.pe']));

    expect(SolicitudDemo::query()->count())->toBe(3);
});

test('el cuarto envío con el mismo correo desde otra IP también se rechaza', function () {
    foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) {
        enviarDemoDesde($ip, ['correo' => 'rosa@muni.gob.pe'])->assertRedirect(route('home'));
    }

    esperaEnMinutos(enviarDemoDesde('10.0.0.4', ['correo' => '  ROSA@muni.gob.pe ']));

    expect(SolicitudDemo::query()->count())->toBe(3);
});

test('otra IP con otro correo no se ve afectada', function () {
    foreach (range(1, 3) as $envio) {
        enviarDemoDesde('10.0.0.1', ['correo' => 'rosa@muni.gob.pe']);
    }

    enviarDemoDesde('10.0.0.9', ['correo' => 'juan@muni.gob.pe'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    expect(SolicitudDemo::query()->where('correo', 'juan@muni.gob.pe')->count())->toBe(1);
});

test('los envíos descartados por el anti-spam también cuentan para el límite', function () {
    foreach (range(1, 3) as $envio) {
        enviarDemoDesde('10.0.0.1', ['correo' => "bot{$envio}@spam.test", 'sitio_web' => 'https://spam.test'])
            ->assertRedirect(route('home'));
    }

    esperaEnMinutos(enviarDemoDesde('10.0.0.1', ['correo' => 'rosa@muni.gob.pe']));

    expect(SolicitudDemo::query()->count())->toBe(0);
});
