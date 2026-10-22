<?php

use App\Enums\Rol;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

function buscarUsuarioPorCorreo(string $email): ?User
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): ?User => User::query()->where('email', $email)->first(),
    );
}

test('crea un Súper Admin global con el correo verificado y le envía el enlace de contraseña', function () {
    Notification::fake();

    $this->artisan('municas:crear-super-admin', ['email' => 'Admin@Ejemplo.pe'])->assertSuccessful();

    $usuario = buscarUsuarioPorCorreo('admin@ejemplo.pe');

    expect($usuario)->not->toBeNull()
        ->and($usuario->rol)->toBe(Rol::SuperAdmin)
        ->and($usuario->tenant_id)->toBeNull()
        ->and($usuario->email_verified_at)->not->toBeNull()
        ->and($usuario->two_factor_confirmed_at)->toBeNull();

    Notification::assertSentTo($usuario, ResetPassword::class);
});

test('rechaza un correo ya registrado sin crear otra cuenta', function () {
    Notification::fake();
    $existente = crearUsuarioGlobal();

    $this->artisan('municas:crear-super-admin', ['email' => $existente->email])->assertFailed();

    Notification::assertNothingSent();
    expect($existente->fresh()->rol)->toBe(Rol::Postulante);
});

test('rechaza un correo inválido', function () {
    Notification::fake();

    $this->artisan('municas:crear-super-admin', ['email' => 'no-es-correo'])->assertFailed();

    expect(buscarUsuarioPorCorreo('no-es-correo'))->toBeNull();
});
