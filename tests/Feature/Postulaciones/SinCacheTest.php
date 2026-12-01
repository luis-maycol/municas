<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// T389 (R-93, R-94): `sin.cache` marca la respuesta como no almacenable y `leer.primary` lee
// del Primary solo mientras dura la petición. T438 amplía la prueba a todas las rutas nuevas.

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
