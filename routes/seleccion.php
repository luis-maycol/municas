<?php

use App\Http\Controllers\Seleccion\ConvocatoriaController;
use App\Http\Controllers\Seleccion\ExportacionController;
use App\Http\Controllers\Seleccion\PostulacionController;
use App\Http\Controllers\Seleccion\SustentoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de selección: RRHH y comité (feature 005, R-90)
|--------------------------------------------------------------------------
|
| Prefijo `/{municipalidad:slug}/seleccion`, nombre `seleccion.` y middleware
| `auth`, `municipalidad`, `rol:rrhh,evaluador`, `sin.cache` y `leer.primary`,
| registrados en bootstrap/app.php antes del portal. PostulacionPolicy decide
| antes y después del cierre con la hora de la BD y la vigencia del comité.
| `{postulacion}` se busca dentro de la convocatoria y `{sustento}`, dentro
| de la postulación (`scopeBindings`).
|
*/

Route::get('/', [ConvocatoriaController::class, 'index'])->name('index');

Route::scopeBindings()->whereNumber(['convocatoria', 'postulacion', 'sustento'])->group(function (): void {
    Route::get('convocatorias/{convocatoria}/postulaciones', [PostulacionController::class, 'index'])->name('postulaciones.index');
    Route::get('convocatorias/{convocatoria}/postulaciones/exportacion', [ExportacionController::class, 'show'])->name('postulaciones.exportar');
    Route::get('convocatorias/{convocatoria}/postulaciones/{postulacion}', [PostulacionController::class, 'show'])->name('postulaciones.show');
    Route::get('convocatorias/{convocatoria}/postulaciones/{postulacion}/sustentos/{sustento}', [SustentoController::class, 'show'])->name('sustentos.show');
});
