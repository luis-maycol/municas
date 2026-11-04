<?php

use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\CambioPlanController;
use App\Http\Controllers\Admin\CorreccionIdentidadController;
use App\Http\Controllers\Admin\DobleFactorController;
use App\Http\Controllers\Admin\EliminacionCuentaController;
use App\Http\Controllers\Admin\EstadoMunicipalidadController;
use App\Http\Controllers\Admin\IdentificadorController;
use App\Http\Controllers\Admin\InvitacionController;
use App\Http\Controllers\Admin\MetricasController;
use App\Http\Controllers\Admin\MunicipalidadController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ResumenController;
use App\Http\Controllers\Admin\SolicitudDemoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas del Súper Admin
|--------------------------------------------------------------------------
|
| Prefijo `/admin`, nombre `admin.` y middleware `auth`, `verified`,
| `rol:super_admin` y `contexto.global`, registrados en bootstrap/app.php.
|
*/

Route::get('/', ResumenController::class)->name('inicio');

Route::resource('municipalidades', MunicipalidadController::class)
    ->parameters(['municipalidades' => 'municipalidad'])
    ->except('destroy');

Route::patch('municipalidades/{municipalidad}/identificador', [IdentificadorController::class, 'update'])
    ->name('municipalidades.identificador.update');

Route::post('municipalidades/{municipalidad}/suspender', [EstadoMunicipalidadController::class, 'suspender'])
    ->name('municipalidades.suspender');

Route::post('municipalidades/{municipalidad}/reactivar', [EstadoMunicipalidadController::class, 'reactivar'])
    ->name('municipalidades.reactivar');

Route::post('municipalidades/{municipalidad}/baja', [EstadoMunicipalidadController::class, 'darDeBaja'])
    ->name('municipalidades.baja');

Route::post('municipalidades/{municipalidad}/invitaciones', [InvitacionController::class, 'store'])
    ->name('municipalidades.invitaciones.store');

Route::resource('planes', PlanController::class)
    ->parameters(['planes' => 'plan'])
    ->except(['show']);

Route::get('correcciones', [CorreccionIdentidadController::class, 'index'])->name('correcciones.index');
Route::patch('correcciones/{solicitud}', [CorreccionIdentidadController::class, 'update'])->name('correcciones.update');
Route::post('correcciones/{solicitud}/validacion', [CorreccionIdentidadController::class, 'validacion'])->name('correcciones.validacion');

Route::get('eliminaciones', [EliminacionCuentaController::class, 'index'])->name('eliminaciones.index');
Route::patch('eliminaciones/{solicitud}', [EliminacionCuentaController::class, 'update'])->name('eliminaciones.update');

Route::get('cambios-plan', [CambioPlanController::class, 'index'])->name('cambios-plan.index');
Route::patch('cambios-plan/{solicitud}', [CambioPlanController::class, 'update'])->name('cambios-plan.update');

Route::get('demos', [SolicitudDemoController::class, 'index'])->name('demos.index');
Route::patch('demos/{solicitud}', [SolicitudDemoController::class, 'update'])->name('demos.update');
Route::post('demos/{solicitud}/anonimizar', [SolicitudDemoController::class, 'anonimizar'])->name('demos.anonimizar');

Route::get('metricas', [MetricasController::class, 'index'])->name('metricas.index');

Route::get('auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');

Route::post('usuarios/{user}/restablecer-doble-factor', [DobleFactorController::class, 'store'])
    ->name('usuarios.restablecer-doble-factor');
