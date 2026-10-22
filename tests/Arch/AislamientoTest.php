<?php

use Illuminate\Support\Str;

/**
 * Devuelve el código de cada archivo PHP de app/ sin comentarios, indexado por su ruta relativa.
 *
 * @return array<string, string>
 */
function codigoDeApp(): array
{
    $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    $codigo = [];

    foreach ($archivos as $archivo) {
        if ($archivo->getExtension() !== 'php') {
            continue;
        }

        $ruta = 'app/'.str_replace('\\', '/', Str::after($archivo->getPathname(), app_path().DIRECTORY_SEPARATOR));

        $codigo[$ruta] = collect(PhpToken::tokenize((string) file_get_contents($archivo->getPathname())))
            ->reject(fn (PhpToken $token): bool => $token->is([T_COMMENT, T_DOC_COMMENT]))
            ->map(fn (PhpToken $token): string => $token->text)
            ->implode('');
    }

    ksort($codigo);

    return $codigo;
}

/**
 * Lista "ruta: patrón" de cada archivo de app/ que usa un patrón fuera de las rutas permitidas.
 *
 * @param  list<string>  $patrones
 * @param  list<string>  $rutasPermitidas  admite comodines (Str::is)
 * @return list<string>
 */
function infractores(array $patrones, array $rutasPermitidas): array
{
    $infractores = [];

    foreach (codigoDeApp() as $ruta => $codigo) {
        if (Str::is($rutasPermitidas, $ruta)) {
            continue;
        }

        foreach ($patrones as $patron) {
            if (str_contains($codigo, $patron)) {
                $infractores[] = "{$ruta}: {$patron}";
            }
        }
    }

    return $infractores;
}

test('sinAislamiento() solo se usa en la lista cerrada de llamadores', function () {
    expect(infractores(['sinAislamiento('], [
        'app/Auth/ProveedorDeUsuarios.php',
        'app/Http/Middleware/ContextoGlobalDeSuperAdmin.php',
        'app/Http/Middleware/ContextoGlobal.php',
        'app/Console/Commands/*',
        'app/Actions/Invitaciones/AceptarInvitacion.php',
        'app/Http/Controllers/InvitacionAceptacionController.php',
        'app/Jobs/Concerns/ConTenant.php',
        'app/Services/MunicipalidadActual.php',
    ]))->toBe([]);
});

test('withoutGlobalScope(s) solo se usa en BelongsToTenant', function () {
    expect(infractores(['withoutGlobalScope(', 'withoutGlobalScopes('], [
        'app/Concerns/BelongsToTenant.php',
    ]))->toBe([]);
});

test('el SQL crudo y CURRENT_TIMESTAMP solo aparecen en RelojDeBaseDeDatos y AceptarInvitacion', function () {
    expect(infractores(['DB::table(', 'DB::select', 'DB::statement(', 'DB::raw(', 'whereRaw(', 'CURRENT_TIMESTAMP'], [
        'app/Services/RelojDeBaseDeDatos.php',
        'app/Actions/Invitaciones/AceptarInvitacion.php',
    ]))->toBe([]);
});

test('la hora de negocio nunca sale de now() ni de Carbon::now() de PHP', function () {
    expect(infractores(['now(', 'Carbon::now('], []))->toBe([]);
});
