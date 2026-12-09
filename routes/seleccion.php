<?php

use App\Http\Controllers\Seleccion\ActaController;
use App\Http\Controllers\Seleccion\ConclusionController;
use App\Http\Controllers\Seleccion\ConvocatoriaController;
use App\Http\Controllers\Seleccion\CurricularController;
use App\Http\Controllers\Seleccion\DesempateController;
use App\Http\Controllers\Seleccion\DesiertaController;
use App\Http\Controllers\Seleccion\EntrevistaController;
use App\Http\Controllers\Seleccion\EscaneoController;
use App\Http\Controllers\Seleccion\EvaluacionController;
use App\Http\Controllers\Seleccion\ExportacionController;
use App\Http\Controllers\Seleccion\FinalesController;
use App\Http\Controllers\Seleccion\PostulacionController;
use App\Http\Controllers\Seleccion\PublicacionController;
use App\Http\Controllers\Seleccion\ReclamoController;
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

Route::scopeBindings()->whereNumber(['convocatoria', 'postulacion', 'sustento', 'acta', 'documento', 'reclamo'])->group(function (): void {
    Route::get('convocatorias/{convocatoria}/postulaciones', [PostulacionController::class, 'index'])->name('postulaciones.index');
    Route::get('convocatorias/{convocatoria}/postulaciones/exportacion', [ExportacionController::class, 'show'])->name('postulaciones.exportar');
    Route::get('convocatorias/{convocatoria}/postulaciones/{postulacion}', [PostulacionController::class, 'show'])->name('postulaciones.show');
    Route::get('convocatorias/{convocatoria}/postulaciones/{postulacion}/sustentos/{sustento}', [SustentoController::class, 'show'])->name('sustentos.show');

    Route::get('convocatorias/{convocatoria}/evaluacion', [EvaluacionController::class, 'index'])->name('evaluacion.index');
    Route::get('convocatorias/{convocatoria}/evaluacion/curricular', [CurricularController::class, 'index'])->name('curricular.index');
    Route::get('convocatorias/{convocatoria}/evaluacion/curricular/{postulacion}', [CurricularController::class, 'show'])->name('curricular.show');
    Route::put('convocatorias/{convocatoria}/evaluacion/curricular/{postulacion}', [CurricularController::class, 'update'])->name('curricular.update');
    Route::get('convocatorias/{convocatoria}/evaluacion/entrevista', [EntrevistaController::class, 'index'])->name('entrevista.index');
    Route::put('convocatorias/{convocatoria}/evaluacion/entrevista/{postulacion}', [EntrevistaController::class, 'update'])->name('entrevista.update');
    Route::get('convocatorias/{convocatoria}/evaluacion/finales', [FinalesController::class, 'index'])->name('finales.index');
    Route::put('convocatorias/{convocatoria}/evaluacion/finales/desempates', [DesempateController::class, 'update'])->name('desempates.update');

    Route::post('convocatorias/{convocatoria}/actas', [ActaController::class, 'store'])->name('actas.store');
    Route::get('convocatorias/{convocatoria}/actas/{acta}', [ActaController::class, 'show'])->name('actas.show');
    Route::post('convocatorias/{convocatoria}/actas/{acta}/escaneo', [EscaneoController::class, 'store'])->name('actas.escaneo.store');
    Route::get('convocatorias/{convocatoria}/actas/{acta}/escaneo', [EscaneoController::class, 'show'])->name('actas.escaneo.show');
    // `{documento}` no es hijo del acta: su pertenencia a la convocatoria la comprueba el controlador.
    Route::post('convocatorias/{convocatoria}/actas/{acta}/escaneo/{documento}/confirmacion', [EscaneoController::class, 'confirmar'])->withoutScopedBindings()->name('actas.escaneo.confirmar');
    Route::post('convocatorias/{convocatoria}/publicaciones', [PublicacionController::class, 'store'])->name('publicaciones.store');
    Route::get('convocatorias/{convocatoria}/reclamos', [ReclamoController::class, 'index'])->name('reclamos.index');
    Route::put('convocatorias/{convocatoria}/reclamos/{reclamo}', [ReclamoController::class, 'update'])->name('reclamos.update');
    Route::post('convocatorias/{convocatoria}/conclusion', [ConclusionController::class, 'store'])->name('conclusion.store');
    Route::post('convocatorias/{convocatoria}/desierta', [DesiertaController::class, 'store'])->name('desierta.store');
});
