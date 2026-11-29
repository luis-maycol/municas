<?php

use App\Http\Controllers\DocumentoPublicoController;
use App\Http\Controllers\PortalController;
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
| CatalogoDeConvocatorias (ADR-09).
|
*/

Route::get('convocatorias', [PortalController::class, 'index'])->name('index');

Route::where(['municipalidad' => '[a-z0-9-]{3,40}', 'convocatoria' => '[0-9]+', 'documento' => '[0-9]+'])->group(function (): void {
    Route::get('{municipalidad}/convocatorias/{convocatoria}', [PortalController::class, 'show'])->name('convocatorias.show');
    Route::get('{municipalidad}/convocatorias/{convocatoria}/documentos/{documento}', DocumentoPublicoController::class)->name('documentos.show');

    // Página de cada municipalidad (FR-033): la última, para que no tape ninguna ruta de primer nivel.
    Route::get('{municipalidad}', [PortalController::class, 'municipalidad'])->name('municipalidad');
});
