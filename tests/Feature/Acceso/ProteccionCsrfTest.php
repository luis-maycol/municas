<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Protección contra CSRF de Laravel 13 (`PreventRequestForgery`, en el grupo `web`). Acepta la
 * petición si el navegador declara `Sec-Fetch-Site: same-origin` o si el token de la sesión
 * coincide; en cualquier otro caso responde 419. En las pruebas Laravel la desactiva
 * (`runningUnitTests()`): aquí se reemplaza por una versión que sí verifica.
 */
beforeEach(function () {
    $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    config(['app.debug' => false]);
});

test('un POST /login sin token responde 419 con la página de error de MuniCAS', function (?string $secFetchSite) {
    $cabeceras = $secFetchSite === null ? [] : ['Sec-Fetch-Site' => $secFetchSite];

    $respuesta = $this->withHeaders($cabeceras)
        ->post(route('login.store'), ['email' => 'alguien@municas.test', 'password' => 'secreta'])
        ->assertStatus(419)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('errors/error')
            ->where('paginaDeError.codigo', 419)
            ->where('paginaDeError.titulo', 'La página expiró')
        );

    expect($respuesta->getContent())->toContain('<title>La página expiró</title>');
    $this->assertGuest();
})->with([
    'sin Sec-Fetch-Site (navegador antiguo o cliente sin navegador)' => [null],
    'desde otro sitio' => ['cross-site'],
    'desde un subdominio del mismo sitio' => ['same-site'],
]);

test('con el token de la sesión, POST /login pasa la verificación', function () {
    $this->withSession(['_token' => 'token-de-prueba'])
        ->post(route('login.store'), [
            '_token' => 'token-de-prueba',
            'email' => 'alguien@municas.test',
            'password' => 'secreta',
        ])
        ->assertStatus(302)
        ->assertSessionHasErrors('email');
});

/**
 * Por esto la prueba manual (borrar las cookies y enviar el login) no dio 419: el navegador
 * marca su propio formulario como `same-origin`, y esa cabecera no la puede poner otro sitio.
 */
test('el formulario del propio sitio pasa sin token gracias a Sec-Fetch-Site: same-origin', function () {
    $this->withHeaders(['Sec-Fetch-Site' => 'same-origin'])
        ->post(route('login.store'), ['email' => 'alguien@municas.test', 'password' => 'secreta'])
        ->assertStatus(302)
        ->assertSessionHasErrors('email');
});

test('toda ruta web que escribe exige el token o el mismo origen', function () {
    $rutas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Ruta $ruta) => in_array('web', $ruta->gatherMiddleware(), true))
        ->flatMap(fn (Ruta $ruta) => collect($ruta->methods())
            ->reject(fn (string $metodo) => in_array($metodo, ['GET', 'HEAD', 'OPTIONS'], true))
            // Cada parámetro vale `1`, salvo que su restricción `where` no lo admita (p. ej. el
            // identificador corto de la postulación de la 005): entonces, uno que la cumpla.
            ->map(fn (string $metodo) => [$metodo, preg_replace_callback('/\{([^}:?]+)[^}]*\}/', function (array $parametro) use ($ruta): string {
                $patron = $ruta->wheres[$parametro[1]] ?? null;

                return $patron === null || preg_match('#^(?:'.$patron.')$#', '1') === 1 ? '1' : 'm01';
            }, $ruta->uri())]));

    expect($rutas)->not->toBeEmpty();

    foreach ($rutas as [$metodo, $uri]) {
        $estado = $this->call($metodo, '/'.ltrim($uri, '/'))->getStatusCode();

        expect($estado)->toBe(419, "{$metodo} /{$uri} respondió {$estado} sin token");
    }
});
