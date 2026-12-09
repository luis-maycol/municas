<?php

use App\Http\Controllers\Postulacion\AsistenteController;
use App\Http\Controllers\Postulacion\ConstanciaController;
use App\Http\Controllers\Postulacion\EnvioController;
use App\Http\Controllers\Postulacion\ReclamoController;
use App\Http\Controllers\Postulacion\ResultadoController;
use App\Http\Controllers\Postulacion\RetiroController;
use App\Http\Controllers\Postulacion\SustentoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas de la postulación (feature 005, R-82)
|--------------------------------------------------------------------------
|
| Prefijo `/{municipalidad}/convocatorias/{convocatoria}/postulacion`, nombre
| `postulacion.` y middleware `auth`, `verified`, `municipalidad`,
| `rol:postulante`, `sin.cache` y `leer.primary`, registrados en
| bootstrap/app.php antes del portal. La municipalidad la fija
| ResolverMunicipalidad desde el identificador corto. La postulación nunca va
| en la ruta: es la del postulante en sesión para esa convocatoria
| (`Postulacion::delPostulanteEn()`), y todo lo demás sale de sus relaciones.
|
*/

Route::get('/', [AsistenteController::class, 'show'])->name('show');
Route::post('/', [AsistenteController::class, 'store'])->name('store');
Route::patch('puesto', [AsistenteController::class, 'puesto'])->name('puesto.update');
Route::patch('requisitos/{requisito}', [AsistenteController::class, 'respuesta'])->whereNumber('requisito')->name('requisitos.update');
Route::patch('bonificaciones', [AsistenteController::class, 'bonificaciones'])->name('bonificaciones.update');
Route::patch('declaraciones', [AsistenteController::class, 'declaraciones'])->name('declaraciones.update');
Route::post('sustentos', [SustentoController::class, 'store'])->name('sustentos.store');
Route::post('sustentos/{sustento}/confirmacion', [SustentoController::class, 'confirmar'])->whereNumber('sustento')->name('sustentos.confirmar');
Route::get('sustentos/{sustento}', [SustentoController::class, 'show'])->whereNumber('sustento')->name('sustentos.show');
Route::delete('sustentos/{sustento}', [SustentoController::class, 'destroy'])->whereNumber('sustento')->name('sustentos.destroy');
Route::post('envios', [EnvioController::class, 'store'])->name('envios.store');
Route::post('retiro', [RetiroController::class, 'store'])->name('retiro.store');
Route::get('constancias/{numero}', [ConstanciaController::class, 'show'])->whereNumber('numero')->name('constancias.show');
Route::get('resultados', [ResultadoController::class, 'show'])->name('resultados.show');
Route::post('reclamos', [ReclamoController::class, 'store'])->middleware('throttle:10,1')->name('reclamos.store');
