<?php

use App\Http\Controllers\ConstanciaPublicaController;
use App\Http\Controllers\DocumentoPublicoController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ResultadosPublicosController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Portal público de convocatorias (feature 004, R-72)
|--------------------------------------------------------------------------
|
| Nombre `portal.` y middleware `web`, sin sesión obligatoria, registrados al final de `then`
| en bootstrap/app.php, después del grupo de RRHH: `/{municipalidad}` no debe capturar rutas
| de primer nivel. No usa el middleware `municipalidad` ni fija la municipalidad actual: un
| RRHH de otra municipalidad ve el portal como cualquier visitante (R-70). `{municipalidad}`
| es el identificador corto y los IDs son numéricos; la lectura la hace
| CatalogoDeConvocatorias (ADR-09). La verificación de constancias (feature 005,
| R-88) es la excepción: agrega `municipalidad` para leer con el Global Scope.
|
*/

Route::get('convocatorias', [PortalController::class, 'index'])->name('index');

Route::where(['municipalidad' => '[a-z0-9-]{3,40}', 'convocatoria' => '[0-9]+', 'documento' => '[0-9]+'])->group(function (): void {
    Route::get('{municipalidad}/convocatorias/{convocatoria}', [PortalController::class, 'show'])->name('convocatorias.show');
    Route::get('{municipalidad}/convocatorias/{convocatoria}/documentos/{documento}', DocumentoPublicoController::class)->name('documentos.show');

    // Verificación de constancias (FR-024, FR-026): sin sesión, del Primary y sin caché (R-88, R-93).
    Route::get('{municipalidad}/constancias/{codigo}', [ConstanciaPublicaController::class, 'show'])
        ->where('codigo', '[0-9A-HJKMNP-TV-Z]{10}')
        ->middleware(['municipalidad', 'leer.primary', 'throttle:30,1', 'sin.cache'])
        ->name('constancias.show');

    // Resultados publicados (FR-025, FR-028, R-107): sin sesión, del Primary, sin caché y sin indexar.
    Route::get('{municipalidad}/convocatorias/{convocatoria}/resultados', [ResultadosPublicosController::class, 'show'])
        ->middleware(['municipalidad', 'sin.indexar', 'sin.cache', 'leer.primary', 'throttle:60,1'])
        ->name('resultados.show');

    // Página de cada municipalidad (FR-033): la última, para que no tape ninguna ruta de primer nivel.
    Route::get('{municipalidad}', [PortalController::class, 'municipalidad'])->name('municipalidad');
});
