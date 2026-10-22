<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;

test('los mensajes de validación y autenticación están en español', function () {
    $errores = validator(['email' => 'x'], ['email' => 'email', 'password' => 'required'])->errors();

    expect($errores->first('email'))->toBe('El campo correo electrónico debe ser un correo electrónico válido.')
        ->and($errores->first('password'))->toBe('El campo contraseña es obligatorio.')
        ->and(__('auth.failed'))->toBe('Estas credenciales no coinciden con nuestros registros.')
        ->and(__('passwords.user'))->toBe('No encontramos ninguna cuenta con ese correo electrónico.');
});

test('los correos de verificación y restablecimiento están en español', function () {
    $usuario = crearUsuarioGlobal(User::factory()->unverified());

    $verificacion = (new VerifyEmail)->toMail($usuario);
    $restablecimiento = (new ResetPassword('token'))->toMail($usuario);

    expect($verificacion->subject)->toBe('Verifica tu correo electrónico')
        ->and($verificacion->actionText)->toBe('Verificar correo electrónico')
        ->and($restablecimiento->subject)->toBe('Restablece tu contraseña')
        ->and($restablecimiento->actionText)->toBe('Restablecer contraseña');
});
