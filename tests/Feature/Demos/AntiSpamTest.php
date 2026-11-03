<?php

use App\Models\Auditoria;
use App\Models\SolicitudDemo;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T181: SolicitarDemoRequest::esAutomatizada() (T180) y ruta `demo.store` (T181).

const HORA_DEL_ENVIO = 1_790_000_000;

/**
 * Envía la demo con la hora de PHP fijada en `REQUEST_TIME`, como la lee el servidor.
 *
 * @param  array<string, mixed>  $datos
 */
function enviarDemoALaHora(array $datos): TestResponse
{
    return test()->withServerVariables(['REQUEST_TIME' => HORA_DEL_ENVIO])
        ->post(route('demo.store'), $datos);
}

test('un envío automatizado responde igual que uno válido y no guarda ni audita nada', function (array $datos) {
    enviarDemoALaHora($datos)
        ->assertStatus(302)
        ->assertRedirect(route('home'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Recibimos tu solicitud; te escribiremos al correo que indicaste.']);

    expect(SolicitudDemo::query()->count())->toBe(0)
        ->and(consultarSinAislamiento(fn (): int => Auditoria::query()->count()))->toBe(0);
})->with([
    'trampa con texto' => fn (): array => datosDeDemo(['sitio_web' => 'https://ofertas.test', 'marca' => marcaDeDemo(10, HORA_DEL_ENVIO)]),
    'marca ausente' => fn (): array => array_diff_key(datosDeDemo(), ['marca' => true]),
    'marca alterada' => fn (): array => datosDeDemo(['marca' => substr(marcaDeDemo(10, HORA_DEL_ENVIO), 0, -4).'AAAA']),
    'marca sin cifrar' => fn (): array => datosDeDemo(['marca' => (string) (HORA_DEL_ENVIO - 10)]),
    'marca de hace 2 s' => fn (): array => datosDeDemo(['marca' => marcaDeDemo(2, HORA_DEL_ENVIO)]),
    'automatizado con campos inválidos' => fn (): array => datosDeDemo(['sitio_web' => 'x', 'correo' => 'no-es-correo', 'marca' => marcaDeDemo(10, HORA_DEL_ENVIO)]),
]);

test('una marca de exactamente 3 s se acepta y se guarda', function () {
    enviarDemoALaHora(datosDeDemo(['marca' => marcaDeDemo(3, HORA_DEL_ENVIO)]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    expect(SolicitudDemo::query()->count())->toBe(1);
});

test('el tiempo mínimo sale de la configuración', function () {
    config()->set('municas.demo_segundos_minimos', 10);

    enviarDemoALaHora(datosDeDemo(['marca' => marcaDeDemo(5, HORA_DEL_ENVIO)]))->assertRedirect(route('home'));
    expect(SolicitudDemo::query()->count())->toBe(0);

    enviarDemoALaHora(datosDeDemo(['marca' => marcaDeDemo(10, HORA_DEL_ENVIO)]))->assertRedirect(route('home'));
    expect(SolicitudDemo::query()->count())->toBe(1);
});

test('la marca que envía la landing es la hora de la petición cifrada', function () {
    $marca = test()->withServerVariables(['REQUEST_TIME' => HORA_DEL_ENVIO])
        ->get(route('home'))
        ->viewData('page')['props']['marca'];

    expect(Crypt::decryptString($marca))->toBe((string) HORA_DEL_ENVIO);
});
