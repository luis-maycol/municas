<?php

use App\Http\Controllers\InvitacionAceptacionController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\PoliticaPrivacidadController;
use App\Http\Controllers\SolicitudDemoController;
use App\Http\Middleware\InicioSegunRol;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');

Route::post('demo', [SolicitudDemoController::class, 'store'])
    ->middleware('throttle:demo')
    ->name('demo.store');

Route::get('politica-privacidad', PoliticaPrivacidadController::class)->name('politica-privacidad');

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('invitaciones/{token}', [InvitacionAceptacionController::class, 'show'])->name('invitaciones.show');
    Route::post('invitaciones/{token}', [InvitacionAceptacionController::class, 'store'])->name('invitaciones.store');
});

Route::middleware(['auth', InicioSegunRol::class, 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

// Una dirección inexistente pasa por el grupo `web` para que su 404 conozca la sesión y
// «Volver al inicio» lleve al inicio de la cuenta. Laravel la evalúa siempre al final.
Route::fallback(fn () => abort(404));
