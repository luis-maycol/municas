<?php

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// T389 (R-93, R-94): `sin.cache` marca la respuesta como no almacenable y `leer.primary` lee
// del Primary solo mientras dura la petición. T438: todas las rutas de la 005 con datos de
// postulaciones llevan ambos.

/**
 * Indica si la conexión por defecto está leyendo de la conexión de escritura.
 */
function leeDelPrimary(): bool
{
    return (fn (): bool => $this->readOnWriteConnection)->call(DB::connection());
}

beforeEach(function () {
    Route::middleware(['web', 'sin.cache'])->group(function (): void {
        Route::get('pruebas-005/sin-cache/respuesta', fn (): string => 'ok');
        Route::get('pruebas-005/sin-cache/redireccion', fn () => redirect()->away('https://archivos.example.test/objeto.pdf'));
    });

    Route::middleware(['web', 'leer.primary'])->get('pruebas-005/leer-primary/respuesta', fn (): array => ['primary' => leeDelPrimary()]);
});

test('sin.cache devuelve no-store y private, también en una redirección', function (string $ruta) {
    $cabecera = (string) $this->get($ruta)->headers->get('Cache-Control');

    expect($cabecera)->toContain('no-store')
        ->and($cabecera)->toContain('private')
        ->and($cabecera)->not->toContain('max-age');
})->with(['respuesta' => '/pruebas-005/sin-cache/respuesta', 'redirección' => '/pruebas-005/sin-cache/redireccion']);

test('leer.primary lee del Primary durante la petición y lo suelta al terminar', function () {
    $this->get('/pruebas-005/leer-primary/respuesta')->assertExactJson(['primary' => true]);

    expect(leeDelPrimary())->toBeFalse();
});

test('toda ruta de la 005 con datos de postulaciones declara sin.cache y leer.primary', function (string $patron) {
    $rutas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $ruta): bool => Str::is($patron, (string) $ruta->getName()));

    $infractoras = $rutas
        ->reject(fn (LaravelRoute $ruta): bool => array_diff(['sin.cache', 'leer.primary'], $ruta->gatherMiddleware()) === [])
        ->map(fn (LaravelRoute $ruta): string => (string) $ruta->getName())
        ->values()
        ->all();

    expect($rutas)->not->toBeEmpty()
        ->and($infractoras)->toBe([]);
})->with(['postulacion.*', 'seleccion.*', 'postulante.postulaciones.*', 'portal.constancias.*']);
