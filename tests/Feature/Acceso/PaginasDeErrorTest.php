<?php

use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Route::middleware('web')->get('prueba-error/{codigo}', function (int $codigo) {
        if ($codigo === 500) {
            throw new RuntimeException('Detalle interno: SQLSTATE[HY000] en /var/www/app/Secreto.php');
        }

        abort($codigo);
    });
});

/**
 * Componente, título y explicación que debe mostrar cada código.
 */
dataset('paginas_de_error', [
    '403' => [403, 'errors/error', 'Acceso denegado'],
    '404' => [404, 'errors/no-encontrado', 'Página no encontrada'],
    '419' => [419, 'errors/error', 'La página expiró'],
    '429' => [429, 'errors/error', 'Demasiadas solicitudes'],
    '500' => [500, 'errors/error', 'Error del servidor'],
    '503' => [503, 'errors/error', 'Servicio no disponible'],
]);

test('cada código renderiza su página de error de MuniCAS sin datos internos', function (int $codigo, string $componente, string $titulo) {
    config(['app.debug' => false]);

    $respuesta = $this->get("/prueba-error/{$codigo}")
        ->assertStatus($codigo)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component($componente)
            ->where('paginaDeError.codigo', $codigo)
            ->where('paginaDeError.titulo', $titulo)
            ->where('paginaDeError.explicacion', fn (string $explicacion) => $explicacion !== '')
            ->where('paginaDeError.inicio', null)
        );

    expect($respuesta->getContent())
        ->toContain("<title>{$titulo}</title>")
        ->not->toContain('SQLSTATE')
        ->not->toContain('Secreto.php')
        ->not->toContain('RuntimeException');
})->with('paginas_de_error');

test('la respuesta JSON de cada código no cambia', function (int $codigo) {
    config(['app.debug' => false]);

    // Lo que Laravel responde por sí solo: el mensaje de `abort()` (vacío) y, sin depuración,
    // «Server Error» para el 500, sin el detalle interno.
    $this->getJson("/prueba-error/{$codigo}")
        ->assertStatus($codigo)
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['message' => $codigo === 500 ? 'Server Error' : '']);
})->with([403, 404, 419, 429, 500, 503]);

test('con depuración activa, el 500 conserva la página de diagnóstico de Laravel', function () {
    config(['app.debug' => true]);

    $respuesta = $this->get('/prueba-error/500')->assertStatus(500);

    expect($respuesta->getContent())->toContain('Detalle interno')
        ->not->toContain('data-page="app"');
});

test('«Volver al inicio» lleva al inicio del tipo de cuenta, o a la portada sin sesión', function (?string $cuenta, ?string $inicio) {
    $usuario = match ($cuenta) {
        'postulante' => crearPostulante()->user,
        'rrhh' => crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create())->conDobleFactor()),
        'super_admin' => superAdminConDobleFactor(),
        default => null,
    };

    if ($usuario !== null) {
        $this->actingAs($usuario);
    }

    $this->get('/prueba-error/403')
        ->assertForbidden()
        ->assertInertia(fn (Assert $pagina) => $pagina->where('paginaDeError.inicio', $inicio));
})->with([
    'sin sesión' => [null, null],
    'postulante' => ['postulante', 'postulante'],
    'RRHH' => ['rrhh', 'panel'],
    'Súper Admin' => ['super_admin', 'panel'],
]);

test('una dirección inexistente también conoce la sesión para elegir el inicio', function () {
    $this->actingAs(superAdminConDobleFactor())
        ->get('/esta-ruta-tampoco-existe')
        ->assertNotFound()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('errors/no-encontrado')
            ->where('paginaDeError.inicio', 'panel')
        );
});

test('el 403 con un motivo propio de MuniCAS lo muestra; el genérico del marco no se muestra en inglés', function () {
    // Rutas de sonda con «_»: un solo segmento con forma de identificador lo tomaría /{municipalidad}.
    Route::middleware('web')->get('_prueba-error-motivo', fn () => abort(403, 'La municipalidad está suspendida: solo se permite consultar.'));
    Route::middleware('web')->get('_prueba-error-politica', fn () => throw new AuthorizationException);

    $this->get('/_prueba-error-motivo')
        ->assertInertia(fn (Assert $pagina) => $pagina->where('paginaDeError.explicacion', 'La municipalidad está suspendida: solo se permite consultar.'));

    $this->get('/_prueba-error-politica')
        ->assertForbidden()
        ->assertInertia(fn (Assert $pagina) => $pagina->where('paginaDeError.explicacion', 'Esta sección no está disponible para la cuenta actual.'));
});

test('el 429 y el 503 conservan la cabecera Retry-After', function (int $codigo) {
    Route::middleware('web')->get('_prueba-error-espera', fn () => abort($codigo, '', ['Retry-After' => '120']));

    $this->get('/_prueba-error-espera')
        ->assertStatus($codigo)
        ->assertHeader('Retry-After', '120')
        ->assertInertia(fn (Assert $pagina) => $pagina->component('errors/error'));
})->with([429, 503]);
