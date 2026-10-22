<?php

use App\Http\Controllers\Admin\IdentificadorController;
use App\Http\Controllers\Admin\InvitacionController;
use App\Http\Controllers\Admin\MunicipalidadController;
use App\Http\Controllers\Admin\PlanController;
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

Route::resource('municipalidades', MunicipalidadController::class)
    ->parameters(['municipalidades' => 'municipalidad'])
    ->except('destroy');

Route::patch('municipalidades/{municipalidad}/identificador', [IdentificadorController::class, 'update'])
    ->name('municipalidades.identificador.update');

Route::post('municipalidades/{municipalidad}/invitaciones', [InvitacionController::class, 'store'])
    ->name('municipalidades.invitaciones.store');

Route::resource('planes', PlanController::class)
    ->parameters(['planes' => 'plan'])
    ->except(['show', 'destroy']);
