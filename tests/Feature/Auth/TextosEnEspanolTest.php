<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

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

test('el marco del starter ya no ofrece la apariencia ni el tema oscuro', function () {
    $html = $this->withUnencryptedCookie('appearance', 'dark')->get(route('login'))->getContent();

    $this->actingAs(crearUsuarioGlobal(User::factory()))->get('/settings/appearance')->assertNotFound();

    expect(Route::has('appearance.edit'))->toBeFalse()
        ->and($html)->not->toContain('class="dark"')
        ->and($html)->toContain('<meta name="color-scheme" content="light">')
        ->and(File::get(resource_path('css/app.css')))->toContain('color-scheme: light');
});

test('la interfaz del starter no conserva textos en inglés ni los enlaces a Laravel', function () {
    $frases = [
        'Log in', 'Log out', 'Sign up', 'Settings', 'Profile settings', 'Dashboard', 'Email address',
        'Forgot your password', 'Remember me', 'Confirm password', 'Delete account', 'Repository',
        'Documentation', 'Two-factor authentication', 'Recovery code', 'Passkey', 'Toggle sidebar',
        'laravel.com', 'github.com/laravel', 'Something went wrong.', 'Failed to fetch QR code',
        'Failed to fetch a setup key', 'Failed to fetch recovery codes',
    ];

    $archivos = collect(File::allFiles(resource_path('js')))
        ->filter(fn ($archivo) => in_array($archivo->getExtension(), ['ts', 'tsx'], true))
        ->reject(fn ($archivo) => str_contains($archivo->getPathname(), 'wayfinder')
            || preg_match('#[\\/]js[\\/](actions|routes)[\\/]#', $archivo->getPathname()));

    $encontradas = [];

    foreach ($archivos as $archivo) {
        $contenido = File::get($archivo->getPathname());

        foreach ($frases as $frase) {
            // Solo texto visible: entre comillas o dentro de JSX, sin identificadores de código.
            if (preg_match('/(["\'>]\s*)'.preg_quote($frase, '/').'(\s*["\'<])/', $contenido)) {
                $encontradas[] = $archivo->getFilename().': '.$frase;
            }
        }
    }

    expect($encontradas)->toBe([]);
});

test('los toasts de la configuración de la cuenta están en español', function () {
    $usuario = superAdminConDobleFactor();

    $this->actingAs($usuario)
        ->patch(route('profile.update'), ['name' => 'Ana Quispe', 'email' => $usuario->email])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Perfil actualizado.']);

    $this->actingAs($usuario)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'clave-nueva-segura-2026',
            'password_confirmation' => 'clave-nueva-segura-2026',
        ])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Contraseña actualizada.']);
});

test('ningún texto traducible del backend queda sin traducción al español', function () {
    $sinTraducir = [];

    foreach (File::allFiles(app_path()) as $archivo) {
        preg_match_all("/__\('([^']+)'\)/", File::get($archivo->getPathname()), $coincidencias);

        foreach ($coincidencias[1] as $clave) {
            if (__($clave) === $clave) {
                $sinTraducir[] = $archivo->getFilename().': '.$clave;
            }
        }
    }

    expect($sinTraducir)->toBe([]);
});

test('el logo de MuniCAS está disponible para la interfaz', function () {
    expect(resource_path('images/logo-municas.png'))->toBeFile();
});
