<?php

use App\Http\Controllers\Postulante\ExperienciaController;
use App\Http\Controllers\Postulante\FormacionController;
use App\Http\Controllers\Postulante\PerfilController;
use App\Http\Controllers\Postulante\PostulacionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas del postulante
|--------------------------------------------------------------------------
|
| Prefijo `/postulante`, nombre `postulante.` y middleware `auth`,
| `rol:postulante` y `contexto.acotado`, registrados en bootstrap/app.php.
| Todo se refiere a la cuenta en sesión: `{formacion}` y `{experiencia}` se
| buscan solo entre las suyas, así que un ID ajeno responde 404.
|
*/

// «Mis postulaciones» (FR-027, R-91): sin caché y leyendo del Primary (R-93).
Route::get('postulaciones', [PostulacionController::class, 'index'])
    ->middleware(['sin.cache', 'leer.primary'])
    ->name('postulaciones.index');

Route::get('perfil', [PerfilController::class, 'show'])->name('perfil.show');
Route::patch('perfil', [PerfilController::class, 'update'])->name('perfil.update');
Route::post('perfil/correo', [PerfilController::class, 'solicitarCambioCorreo'])->name('perfil.correo.store');
Route::get('perfil/correo/{token}', [PerfilController::class, 'confirmarCambioCorreo'])->name('perfil.correo.confirmar');
Route::post('perfil/correcciones', [PerfilController::class, 'solicitarCorreccion'])->name('perfil.correcciones.store');
Route::post('perfil/eliminacion', [PerfilController::class, 'solicitarEliminacion'])->name('perfil.eliminacion.store');

Route::resource('formaciones', FormacionController::class)
    ->parameters(['formaciones' => 'formacion'])
    ->except(['index', 'show']);

Route::resource('experiencias', ExperienciaController::class)
    ->parameters(['experiencias' => 'experiencia'])
    ->except(['index', 'show']);
