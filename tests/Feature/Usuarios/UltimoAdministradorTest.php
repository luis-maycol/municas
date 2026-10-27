<?php

use App\Actions\Usuarios\AsignarRol;
use App\Actions\Usuarios\DesactivarUsuario;
use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

const MENSAJE_ULTIMO_ADMINISTRADOR = 'La municipalidad debe conservar al menos un administrador de RRHH activo.';

const MENSAJE_DESACTIVARSE_A_SI_MISMO = 'La cuenta propia no se puede desactivar.';

/**
 * Deja la municipalidad como actual, igual que `ResolverMunicipalidad` en una petición. Las
 * cuentas globales (Súper Admin) se crean antes: con municipalidad actual, BelongsToTenant
 * les asignaría su `tenant_id`.
 */
function municipalidadDeAdministradores(): Municipalidad
{
    $municipalidad = Municipalidad::factory()->create();
    app(MunicipalidadActual::class)->establecer($municipalidad);

    return $municipalidad;
}

/**
 * Errores de validación que lanza la acción; vacío si no lanzó ninguno.
 *
 * @return array<string, list<string>>
 */
function erroresDeLaAccion(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $excepcion) {
        return $excepcion->errors();
    }

    return [];
}

function rrhhActivosDe(Municipalidad $municipalidad): int
{
    return User::query()
        ->where('tenant_id', $municipalidad->id)
        ->where('rol', Rol::Rrhh)
        ->whereNull('desactivado_en')
        ->count();
}

test('desactivar al único RRHH activo se rechaza, aunque haya otro RRHH desactivado', function () {
    $superAdmin = crearUsuarioGlobal(User::factory()->superAdmin());
    $municipalidad = municipalidadDeAdministradores();
    $unico = User::factory()->rrhh($municipalidad)->create();
    User::factory()->rrhh($municipalidad)->desactivado()->create();

    $errores = erroresDeLaAccion(fn () => app(DesactivarUsuario::class)->ejecutar($unico, $superAdmin));

    expect($errores)->toBe(['usuario' => [MENSAJE_ULTIMO_ADMINISTRADOR]])
        ->and($unico->refresh()->desactivado_en)->toBeNull();
});

test('pasar a evaluador al único RRHH activo se rechaza', function () {
    $municipalidad = municipalidadDeAdministradores();
    $unico = User::factory()->rrhh($municipalidad)->create();

    $errores = erroresDeLaAccion(fn () => app(AsignarRol::class)->ejecutar($unico, Rol::Evaluador));

    expect($errores)->toBe(['usuario' => [MENSAJE_ULTIMO_ADMINISTRADOR]])
        ->and($unico->refresh()->rol)->toBe(Rol::Rrhh);
});

test('un RRHH no puede desactivarse a sí mismo aunque haya otro RRHH activo', function () {
    $municipalidad = municipalidadDeAdministradores();
    $rrhh = User::factory()->rrhh($municipalidad)->create();
    User::factory()->rrhh($municipalidad)->create();

    $errores = erroresDeLaAccion(fn () => app(DesactivarUsuario::class)->ejecutar($rrhh, $rrhh));

    expect($errores)->toBe(['usuario' => [MENSAJE_DESACTIVARSE_A_SI_MISMO]])
        ->and($rrhh->refresh()->desactivado_en)->toBeNull();
});

test('dos desactivaciones de los dos últimos RRHH dejan al menos uno activo', function () {
    $superAdmin = crearUsuarioGlobal(User::factory()->superAdmin());
    $municipalidad = municipalidadDeAdministradores();
    $primero = User::factory()->rrhh($municipalidad)->create();
    $segundo = User::factory()->rrhh($municipalidad)->create();

    $erroresDeLaPrimera = erroresDeLaAccion(fn () => app(DesactivarUsuario::class)->ejecutar($primero, $segundo));
    $erroresDeLaSegunda = erroresDeLaAccion(fn () => app(DesactivarUsuario::class)->ejecutar($segundo, $superAdmin));

    expect($erroresDeLaPrimera)->toBe([])
        ->and($erroresDeLaSegunda)->toBe(['usuario' => [MENSAJE_ULTIMO_ADMINISTRADOR]])
        ->and(rrhhActivosDe($municipalidad))->toBe(1)
        ->and($segundo->refresh()->desactivado_en)->toBeNull();
});

test('dos cambios a evaluador de los dos últimos RRHH dejan al menos uno activo', function () {
    $municipalidad = municipalidadDeAdministradores();
    $primero = User::factory()->rrhh($municipalidad)->create();
    $segundo = User::factory()->rrhh($municipalidad)->create();

    $erroresDelPrimero = erroresDeLaAccion(fn () => app(AsignarRol::class)->ejecutar($primero, Rol::Evaluador));
    $erroresDelSegundo = erroresDeLaAccion(fn () => app(AsignarRol::class)->ejecutar($segundo, Rol::Evaluador));

    expect($erroresDelPrimero)->toBe([])
        ->and($erroresDelSegundo)->toBe(['usuario' => [MENSAJE_ULTIMO_ADMINISTRADOR]])
        ->and(rrhhActivosDe($municipalidad))->toBe(1);
});

test('DesactivarUsuario y AsignarRol bloquean con FOR UPDATE a los RRHH activos del tenant dentro de su transacción', function (Closure $ejecutar) {
    $municipalidad = municipalidadDeAdministradores();
    $primero = User::factory()->rrhh($municipalidad)->create();
    $segundo = User::factory()->rrhh($municipalidad)->create();
    $nivelPrevio = DB::transactionLevel();
    $bloqueos = [];

    DB::listen(function (QueryExecuted $consulta) use (&$bloqueos): void {
        if (str_contains(strtolower($consulta->sql), 'for update')) {
            $bloqueos[] = ['sql' => $consulta->sql, 'bindings' => $consulta->bindings, 'nivel' => DB::transactionLevel()];
        }
    });

    $ejecutar($primero, $segundo);

    $bloqueoDeRrhh = collect($bloqueos)->first(
        fn (array $bloqueo): bool => preg_match('/from `users`.*`rol` = \?.*`desactivado_en` is null/i', $bloqueo['sql']) === 1
            && in_array(Rol::Rrhh->value, $bloqueo['bindings'], true)
            && in_array($municipalidad->id, $bloqueo['bindings'], true),
    );

    expect($bloqueoDeRrhh)->not->toBeNull()
        ->and($bloqueoDeRrhh['nivel'])->toBeGreaterThan($nivelPrevio)
        ->and(collect($bloqueos)->pluck('sql')->implode(' '))->not->toContain('convocatorias');
})->with([
    'DesactivarUsuario' => fn (User $primero, User $segundo) => app(DesactivarUsuario::class)->ejecutar($primero, $segundo),
    'AsignarRol' => fn (User $primero, User $segundo) => app(AsignarRol::class)->ejecutar($primero, Rol::Evaluador),
]);
