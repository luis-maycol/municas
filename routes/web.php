<?php

use App\Http\Controllers\InvitacionAceptacionController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('invitaciones/{token}', [InvitacionAceptacionController::class, 'show'])->name('invitaciones.show');
    Route::post('invitaciones/{token}', [InvitacionAceptacionController::class, 'store'])->name('invitaciones.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
