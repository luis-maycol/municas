<?php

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
|
*/

Route::get('usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
