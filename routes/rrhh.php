<?php

use App\Http\Controllers\Rrhh\AuditoriaController;
use App\Http\Controllers\Rrhh\ComiteController;
use App\Http\Controllers\Rrhh\ComunicadoController;
use App\Http\Controllers\Rrhh\ConvocatoriaController;
use App\Http\Controllers\Rrhh\CronogramaController;
use App\Http\Controllers\Rrhh\DobleFactorController;
use App\Http\Controllers\Rrhh\DocumentoController;
use App\Http\Controllers\Rrhh\EvaluacionController;
use App\Http\Controllers\Rrhh\InvitacionController;
use App\Http\Controllers\Rrhh\MiPlanController;
use App\Http\Controllers\Rrhh\ProrrogaController;
use App\Http\Controllers\Rrhh\PuestoController;
use App\Http\Controllers\Rrhh\UsuarioController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas del personal de RRHH
|--------------------------------------------------------------------------
|
| Prefijo `/{municipalidad:slug}/rrhh`, nombre `rrhh.` y middleware `auth`,
| `municipalidad` y `rol:rrhh`, registrados en bootstrap/app.php. Se carga
| al final para que `/{municipalidad}` no capture rutas de primer nivel.
| `{usuario}`, `{invitacion}`, `{solicitud}` y `{convocatoria}` se resuelven con el Global
| Scope: un ID de otra municipalidad responde 404. `{puesto}` además se busca dentro de su
| convocatoria (`scopeBindings`).
|
*/

Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
Route::get('usuarios/create', [UsuarioController::class, 'create'])->name('usuarios.create');
Route::post('usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
Route::patch('usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update');
Route::post('usuarios/{usuario}/desactivar', [UsuarioController::class, 'desactivar'])->name('usuarios.desactivar');
Route::post('usuarios/{usuario}/reactivar', [UsuarioController::class, 'reactivar'])->name('usuarios.reactivar');
Route::post('usuarios/{usuario}/restablecer-doble-factor', [DobleFactorController::class, 'store'])->name('usuarios.restablecer-doble-factor');
Route::post('invitaciones/{invitacion}/reemitir', [InvitacionController::class, 'store'])->name('invitaciones.reemitir');
Route::get('auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
Route::get('plan', [MiPlanController::class, 'show'])->name('plan.show');
Route::post('plan/solicitudes', [MiPlanController::class, 'store'])->name('plan.solicitudes.store');
Route::post('plan/solicitudes/{solicitud}/retirar', [MiPlanController::class, 'retirar'])->name('plan.solicitudes.retirar');

Route::get('convocatorias', [ConvocatoriaController::class, 'index'])->name('convocatorias.index');
Route::get('convocatorias/create', [ConvocatoriaController::class, 'create'])->name('convocatorias.create');
Route::post('convocatorias', [ConvocatoriaController::class, 'store'])->name('convocatorias.store');
Route::get('convocatorias/{convocatoria}', [ConvocatoriaController::class, 'show'])->whereNumber('convocatoria')->name('convocatorias.show');
Route::patch('convocatorias/{convocatoria}', [ConvocatoriaController::class, 'update'])->whereNumber('convocatoria')->name('convocatorias.update');
Route::delete('convocatorias/{convocatoria}', [ConvocatoriaController::class, 'destroy'])->whereNumber('convocatoria')->name('convocatorias.destroy');

Route::scopeBindings()->whereNumber(['convocatoria', 'puesto', 'documento'])->group(function (): void {
    Route::post('convocatorias/{convocatoria}/publicar', [ConvocatoriaController::class, 'publicar'])->name('convocatorias.publicar');
    Route::post('convocatorias/{convocatoria}/cancelar', [ConvocatoriaController::class, 'cancelar'])->name('convocatorias.cancelar');
    Route::post('convocatorias/{convocatoria}/copiar', [ConvocatoriaController::class, 'copiar'])->name('convocatorias.copiar');
    Route::post('convocatorias/{convocatoria}/comunicados', [ComunicadoController::class, 'store'])->name('comunicados.store');

    Route::post('convocatorias/{convocatoria}/puestos', [PuestoController::class, 'store'])->name('puestos.store');
    Route::post('convocatorias/{convocatoria}/puestos/orden', [PuestoController::class, 'ordenar'])->name('puestos.ordenar');
    Route::patch('convocatorias/{convocatoria}/puestos/{puesto}', [PuestoController::class, 'update'])->name('puestos.update');
    Route::delete('convocatorias/{convocatoria}/puestos/{puesto}', [PuestoController::class, 'destroy'])->name('puestos.destroy');

    Route::put('convocatorias/{convocatoria}/cronograma', [CronogramaController::class, 'update'])->name('cronograma.update');
    Route::put('convocatorias/{convocatoria}/cronograma/posteriores', [CronogramaController::class, 'posteriores'])->name('cronograma.posteriores');
    Route::post('convocatorias/{convocatoria}/prorrogas', [ProrrogaController::class, 'store'])->name('prorrogas.store');
    Route::put('convocatorias/{convocatoria}/evaluacion', [EvaluacionController::class, 'update'])->name('evaluacion.update');
    Route::put('convocatorias/{convocatoria}/comite', [ComiteController::class, 'update'])->name('comite.update');
    Route::post('convocatorias/{convocatoria}/comite/reemplazos', [ComiteController::class, 'reemplazar'])->name('comite.reemplazar');

    Route::post('convocatorias/{convocatoria}/documentos', [DocumentoController::class, 'store'])->name('documentos.store');
    Route::post('convocatorias/{convocatoria}/documentos/{documento}/confirmar', [DocumentoController::class, 'confirmar'])->name('documentos.confirmar');
    Route::get('convocatorias/{convocatoria}/documentos/{documento}', [DocumentoController::class, 'show'])->name('documentos.show');
    Route::delete('convocatorias/{convocatoria}/documentos/{documento}', [DocumentoController::class, 'destroy'])->name('documentos.destroy');
});
