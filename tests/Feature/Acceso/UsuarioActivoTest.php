<?php

use App\Listeners\RegistrarAutenticacionEnSesion;
use App\Models\User;

test('el inicio de sesión guarda municas.autenticado_en en la sesión', function () {
    $usuario = crearUsuarioGlobal();

    $this->post(route('login.store'), [
        'email' => $usuario->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    expect(session(RegistrarAutenticacionEnSesion::CLAVE_DE_SESION))->toBeString();
});

test('un usuario activo sin sesiones invalidadas sigue navegando', function () {
    $usuario = superAdminConDobleFactor();

    $this->actingAs($usuario)
        ->get(route('admin.inicio'))
        ->assertOk();
});

test('un usuario desactivado es expulsado en su siguiente petición', function () {
    $usuario = crearUsuarioGlobal(User::factory()->desactivado());

    $this->actingAs($usuario)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $this->assertGuest();
});

test('un usuario anonimizado es expulsado en su siguiente petición', function () {
    $usuario = crearUsuarioGlobal(User::factory()->state(['anonimizado_en' => now()]));

    $this->actingAs($usuario)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('una sesión sin municas.autenticado_en y con sesiones_invalidadas_en fijado es expulsada', function () {
    $usuario = crearUsuarioGlobal(User::factory()->state(['sesiones_invalidadas_en' => now()->subDay()]));

    $this->actingAs($usuario)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $this->assertGuest();
});

test('una sesión iniciada antes de sesiones_invalidadas_en es expulsada', function () {
    $usuario = crearUsuarioGlobal(User::factory()->state(['sesiones_invalidadas_en' => now()]));

    $this->actingAs($usuario)
        ->withSession([RegistrarAutenticacionEnSesion::CLAVE_DE_SESION => now()->subHour()->toISOString()])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('una sesión iniciada después de sesiones_invalidadas_en sigue vigente', function () {
    $usuario = crearUsuarioGlobal(User::factory()->superAdmin()->conDobleFactor()->state(['sesiones_invalidadas_en' => now()->subHour()]));

    $this->actingAs($usuario)
        ->withSession([RegistrarAutenticacionEnSesion::CLAVE_DE_SESION => now()->toISOString()])
        ->get(route('admin.inicio'))
        ->assertOk();
});
