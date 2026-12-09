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

    expect($verificacion->subject)->toBe('Verificación del correo electrónico')
        ->and($verificacion->actionText)->toBe('Verificar correo electrónico')
        ->and($restablecimiento->subject)->toBe('Restablecimiento de contraseña')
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
        'Failed to fetch a setup key', 'Failed to fetch recovery codes', 'Laravel',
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

test('los textos de los paquetes que llegan al usuario tienen traducción al español', function () {
    $carpetas = [
        'laravel/framework/src/Illuminate/Foundation/Exceptions/views',
        'laravel/framework/src/Illuminate/Notifications/resources/views',
        'laravel/framework/src/Illuminate/Mail/resources/views/html',
        'laravel/fortify/src/Actions',
        'laravel/fortify/src/Http',
        'laravel/passkeys/src',
    ];

    $sinTraducir = [];

    foreach ($carpetas as $carpeta) {
        foreach (File::allFiles(base_path('vendor/'.$carpeta)) as $archivo) {
            // `__('…')` y `@lang('…')`, y los mensajes de InvalidPasskeyException::make('…').
            preg_match_all("/(?:__|@lang|::make)\(\s*'([^']+)'/", File::get($archivo->getPathname()), $coincidencias);

            foreach (array_unique($coincidencias[1]) as $clave) {
                if (__($clave) === $clave) {
                    $sinTraducir[] = $archivo->getFilename().': '.$clave;
                }
            }
        }
    }

    expect($sinTraducir)->toBe([]);
});

test('las páginas de error del framework se muestran en español', function () {
    $html = $this->actingAs(crearUsuarioGlobal(User::factory()))
        ->get(route('admin.municipalidades.index'))
        ->assertForbidden()
        ->getContent();

    expect($html)->toContain('<html lang="es">')
        ->and($html)->toContain('<title>Acceso denegado</title>')
        ->and($html)->toContain('Esta sección no está disponible para la cuenta actual.')
        ->and($html)->not->toContain('Forbidden');
});

test('el nombre por defecto de la aplicación es MuniCAS y no Laravel', function () {
    expect(File::get(config_path('app.php')))->toContain("env('APP_NAME', 'MuniCAS')")
        ->and(File::get(resource_path('views/app.blade.php')))->not->toContain('Laravel');
});

/**
 * Archivos del panel (RRHH, evaluador, Súper Admin) y de las páginas compartidas (acceso,
 * errores, configuración de la cuenta, invitaciones), que usan trato neutro (docs/design.md).
 *
 * @return list<string>
 */
function archivosDeTratoNeutro(): array
{
    $delPostulante = [
        'pages/postulante/', 'pages/auth/register.tsx', 'pages/auth/registro-cerrado.tsx', 'pages/legal/', 'layouts/postulante-layout.tsx',
        // Cabecera pública del registro y la política: es del área del postulante.
        'layouts/publico-layout.tsx',
        'components/aviso-cambio-correo.tsx', 'components/contador-del-tope.tsx',
        'components/experiencia-formulario.tsx', 'components/formacion-formulario.tsx',
        'Postulante/', 'Postulantes/', 'CreateNewUser.php', 'PostulantePolicy.php', 'InicioSegunRol.php',
        'CorreccionIdentidadResuelta.php', 'CorreoAnteriorCambiado.php', 'EliminacionCuentaResuelta.php',
        'ValidacionCorreccionIdentidad.php', 'VerificarCorreoNuevo.php',
        // Solo hablan al postulante: el aviso de Mi perfil, y el registro y la verificación del correo.
        'Settings/ProfileController.php', 'FortifyServiceProvider.php',
        // Landing comercial pública: tutea (FR-038). Adelantado en T167; T214 completa el área pública.
        'pages/landing.tsx', 'components/landing/',
        // Formulario público de demo de la landing: también tutea (FR-038, US3).
        'Requests/SolicitarDemoRequest.php', 'Controllers/SolicitudDemoController.php',
        // Portal público de convocatorias de la 004: tutea como la landing (FR-035).
        'pages/portal/', 'components/portal/',
        // Postulación de la 005: tutea con el postulante (tasks.md, convenciones).
        'pages/postulacion/', 'components/postulacion/', 'Controllers/Postulacion/', 'Requests/Postulacion/',
        'CompletitudDelEnvio.php', 'ResultadoDelEnvio.php', 'Actions/Postulaciones/', 'Jobs/VerificarSustento.php',
        // Subida con progreso: por ahora solo la usa el expediente del postulante (US2).
        'components/archivos/',
        // Preguntas frecuentes del asistente virtual del portal (feature 007): el asistente las
        // repite al ciudadano y tutea, como el portal (R-128).
        'PreguntasFrecuentesDelAsistente.php',
    ];

    return collect([
        ...File::allFiles(resource_path('js/pages')),
        ...File::allFiles(resource_path('js/layouts')),
        ...File::allFiles(resource_path('js/components')),
        ...File::allFiles(app_path()),
        ...File::allFiles(lang_path()),
    ])
        ->map(fn ($archivo) => str_replace('\\', '/', $archivo->getPathname()))
        ->reject(fn (string $ruta) => str_contains($ruta, 'components/ui/') || str_contains($ruta, '.test.'))
        ->reject(fn (string $ruta) => collect($delPostulante)->contains(fn (string $parte) => str_contains($ruta, $parte)))
        ->values()
        ->all();
}

/**
 * @param  list<string>  $archivos
 * @param  list<string>  $formas
 * @return list<string>
 */
function formasEncontradas(array $archivos, array $formas): array
{
    $encontradas = [];

    foreach ($archivos as $ruta) {
        $textos = textosDe($ruta);

        foreach ($formas as $forma) {
            if (preg_match('/(?<![\p{L}])'.$forma.'(?![\p{L}])/iu', $textos)) {
                $encontradas[] = basename($ruta).': '.$forma;
            }
        }
    }

    return $encontradas;
}

test('ningún texto de MuniCAS usa formas de usted', function () {
    $formas = [
        'usted', 'comun[ií]quese', 'int[eé]ntelo', 'ingrese', 'desactive', 'solicite', 'vuelva a',
        'revise', 'elija', 'escriba', 'abra', 'defina', 'ignore', 'pida', 'seleccione', 'introduzca',
        'verifique', 'aseg[uú]rese', 'espere', 'olvid[oó] su', 'le invita',
    ];

    $archivos = collect([
        ...File::allFiles(resource_path('js')),
        ...File::allFiles(app_path()),
        ...File::allFiles(lang_path()),
    ])
        ->map(fn ($archivo) => str_replace('\\', '/', $archivo->getPathname()))
        ->filter(fn (string $ruta) => in_array(pathinfo($ruta, PATHINFO_EXTENSION), ['php', 'ts', 'tsx', 'json'], true))
        ->reject(fn (string $ruta) => preg_match('#/js/(actions|routes|wayfinder|components/ui)/#', $ruta) === 1
            // Contenido legal provisional: lo define el área legal (T128).
            || str_contains($ruta, 'pages/legal/'))
        ->values()
        ->all();

    expect(formasEncontradas($archivos, $formas))->toBe([]);
});

test('el panel y las páginas compartidas no tutean', function () {
    $formas = [
        'tu', 'tus', 'te', 'ti', 'puedes', 'podrás', 'quieres', 'tienes', 'debes', 'necesitas',
        'ingresa', 'elige', 'escribe', 'inténtalo', 'vuelve', 'olvidaste', 'regístrate', 'haz', 'revisa',
    ];

    expect(formasEncontradas(archivosDeTratoNeutro(), $formas))->toBe([]);
});

test('el logo definitivo de MuniCAS está disponible para la interfaz y como ícono del sitio', function () {
    expect(resource_path('images/logo-municas-simbolo.svg'))->toBeFile()
        ->and(resource_path('images/logo-municas.png'))->not->toBeFile()
        ->and(public_path('favicon.svg'))->toBeFile()
        ->and(public_path('favicon.ico'))->toBeFile()
        ->and(public_path('apple-touch-icon.png'))->toBeFile();
});

/**
 * Archivos de la landing, la demo y las pantallas nuevas del panel de la 002 (T214).
 *
 * @return list<string>
 */
function archivosDeLa002(): array
{
    $sueltos = [
        resource_path('js/pages/landing.tsx'),
        resource_path('js/pages/admin/demos/index.tsx'),
        resource_path('js/pages/admin/cambios-plan/index.tsx'),
        resource_path('js/pages/admin/inicio.tsx'),
        resource_path('js/pages/admin/planes/index.tsx'),
        resource_path('js/pages/rrhh/plan/show.tsx'),
        resource_path('js/components/plan-formulario.tsx'),
        resource_path('js/layouts/auth/auth-dos-columnas-layout.tsx'),
        app_path('Http/Controllers/SolicitudDemoController.php'),
        app_path('Http/Requests/SolicitarDemoRequest.php'),
        app_path('Http/Controllers/Admin/SolicitudDemoController.php'),
        app_path('Http/Requests/Admin/AtenderDemoRequest.php'),
        app_path('Http/Controllers/Admin/CambioPlanController.php'),
        app_path('Http/Requests/Admin/ResolverCambioPlanRequest.php'),
        app_path('Http/Controllers/Rrhh/MiPlanController.php'),
        app_path('Http/Requests/Rrhh/SolicitarCambioPlanRequest.php'),
        app_path('Notifications/CambioPlanResuelto.php'),
    ];

    return collect(File::allFiles(resource_path('js/components/landing')))
        ->map(fn ($archivo) => $archivo->getPathname())
        ->reject(fn (string $ruta) => str_contains($ruta, '.test.'))
        ->merge($sueltos)
        ->map(fn (string $ruta) => str_replace('\\', '/', $ruta))
        ->values()
        ->all();
}

test('la landing, la demo y las pantallas nuevas del panel no conservan textos en inglés de plantilla', function () {
    $frases = [
        'Pricing', 'Plans', 'Features', 'Get started', 'Start free', 'Free trial', 'Sign in', 'Contact us',
        'Contact sales', 'Request a demo', 'Book a demo', 'Learn more', 'Submit', 'Send', 'Cancel', 'Save',
        'Delete', 'Edit', 'Approve', 'Reject', 'Pending', 'Status', 'Monthly', 'Quarterly', 'Yearly',
        'Annual', 'per month', 'per year', 'Most popular', 'Recommended', 'Overview', 'Home', 'Back',
        'Next', 'Previous', 'Loading', 'No results', 'Search', 'Message', 'Name', 'Email', 'Phone',
        'Privacy policy', 'Terms', 'All rights reserved', 'FAQ', 'Frequently asked questions', 'Lorem ipsum',
    ];

    $archivos = archivosDeLa002();
    $encontradas = [];

    foreach ($archivos as $ruta) {
        expect($ruta)->toBeFile();
        $textos = textosDe($ruta);

        foreach ($frases as $frase) {
            // Solo texto visible: la frase sola entre comillas o dentro de JSX.
            if (preg_match('/(["\'>]\s*)'.preg_quote($frase, '/').'(\s*["\'<])/', $textos)) {
                $encontradas[] = basename($ruta).': '.$frase;
            }
        }
    }

    expect($encontradas)->toBe([]);
});

test('la landing y la demo pública tutean; el inicio de sesión y el panel de la 002 siguen en trato neutro', function () {
    $neutros = archivosDeTratoNeutro();
    $publicos = collect(archivosDeLa002())
        ->filter(fn (string $ruta) => str_contains($ruta, 'landing') || str_ends_with($ruta, 'Http/Controllers/SolicitudDemoController.php') || str_contains($ruta, 'SolicitarDemoRequest.php'));

    expect($publicos)->toHaveCount(collect(File::allFiles(resource_path('js/components/landing')))->reject(fn ($archivo) => str_contains($archivo->getFilename(), '.test.'))->count() + 3);

    foreach ($publicos as $ruta) {
        expect(in_array($ruta, $neutros, true))->toBeFalse("{$ruta} debería estar en el área pública con tuteo");
    }

    foreach (collect(archivosDeLa002())->diff($publicos) as $ruta) {
        expect(in_array($ruta, $neutros, true))->toBeTrue("{$ruta} debería seguir en el control de trato neutro");
    }

    expect(in_array(str_replace('\\', '/', resource_path('js/pages/auth/login.tsx')), $neutros, true))->toBeTrue();
});
