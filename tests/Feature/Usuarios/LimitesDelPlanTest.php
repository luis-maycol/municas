<?php

use App\Actions\Invitaciones\ReemplazarInvitacion;
use App\Actions\Usuarios\CrearUsuarioDeMunicipalidad;
use App\Actions\Usuarios\ReactivarUsuario;
use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\InvitacionRecibida;
use App\Services\LimitesDelPlan;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Municipalidad actual (como en una petición) con un plan de `$maxUsuarios`.
 */
function municipalidadConLimite(int $maxUsuarios): Municipalidad
{
    $municipalidad = Municipalidad::factory()->create([
        'plan_id' => Plan::factory()->create(['nombre' => 'Plan Básico', 'max_usuarios' => $maxUsuarios])->id,
    ]);
    app(MunicipalidadActual::class)->establecer($municipalidad);

    return $municipalidad;
}

/**
 * Dos usuarios activos y una invitación pendiente vigente (cuentan: 3), más lo que no cuenta:
 * un desactivado y las invitaciones usada, reemplazada y vencida.
 */
function usoDeTresUsuarios(Municipalidad $municipalidad): User
{
    User::factory()->rrhh($municipalidad)->create();
    User::factory()->evaluador($municipalidad)->create();
    Invitacion::factory()->create(['tenant_id' => $municipalidad->id]);

    $desactivado = User::factory()->evaluador($municipalidad)->desactivado()->create();
    Invitacion::factory()->usada()->create(['tenant_id' => $municipalidad->id]);
    Invitacion::factory()->reemplazada()->create(['tenant_id' => $municipalidad->id]);
    $vencida = Invitacion::factory()->create(['tenant_id' => $municipalidad->id]);
    DB::update('UPDATE invitaciones SET vence_en = CURRENT_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE id = ?', [$vencida->id]);

    return $desactivado;
}

/**
 * @return array<string, list<string>>
 */
function erroresDelLimite(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $excepcion) {
        return $excepcion->errors();
    }

    return [];
}

function crearUsuarioDePrueba(Municipalidad $municipalidad, string $email = 'nuevo@muni.pe'): Invitacion
{
    return app(CrearUsuarioDeMunicipalidad::class)->ejecutar($municipalidad, $email, 'Usuario Nuevo', Rol::Evaluador);
}

test('cuentan los activos y las invitaciones pendientes vigentes; no los desactivados ni las invitaciones usadas, reemplazadas o vencidas', function (int $maxUsuarios, bool $puedeCrear) {
    $municipalidad = municipalidadConLimite($maxUsuarios);
    usoDeTresUsuarios($municipalidad);

    expect(app(LimitesDelPlan::class)->puedeCrearUsuario($municipalidad))->toBe($puedeCrear);
})->with([
    'límite 3, uso 3' => [3, false],
    'límite 4, uso 3' => [4, true],
]);

test('al alcanzar max_usuarios crear un usuario se rechaza con el límite en el mensaje y no se invita a nadie', function () {
    Notification::fake();
    $municipalidad = municipalidadConLimite(3);
    usoDeTresUsuarios($municipalidad);

    $errores = erroresDelLimite(fn () => crearUsuarioDePrueba($municipalidad));

    expect($errores)->toHaveKey('plan')
        ->and($errores['plan'][0])->toContain('límite de 3 usuarios')
        ->and($errores['plan'][0])->toBe(app(LimitesDelPlan::class)->motivoDeRechazo($municipalidad))
        ->and(Invitacion::query()->where('email', 'nuevo@muni.pe')->exists())->toBeFalse();
    Notification::assertNothingSent();
});

test('bajo el límite crear un usuario emite su invitación', function () {
    Notification::fake();
    $municipalidad = municipalidadConLimite(4);
    usoDeTresUsuarios($municipalidad);

    $invitacion = crearUsuarioDePrueba($municipalidad);

    expect($invitacion->tenant_id)->toBe($municipalidad->id)
        ->and(app(LimitesDelPlan::class)->puedeCrearUsuario($municipalidad))->toBeFalse();
});

test('reactivar se trata como alta y respeta el límite', function (int $maxUsuarios, bool $reactiva) {
    $municipalidad = municipalidadConLimite($maxUsuarios);
    $desactivado = usoDeTresUsuarios($municipalidad);

    $errores = erroresDelLimite(fn () => app(ReactivarUsuario::class)->ejecutar($desactivado));

    expect($errores === [])->toBe($reactiva)
        ->and($desactivado->refresh()->desactivado_en === null)->toBe($reactiva);

    if (! $reactiva) {
        expect($errores['plan'][0])->toContain("límite de {$maxUsuarios} usuarios");
    }
})->with([
    'en el límite' => [3, false],
    'bajo el límite' => [4, true],
]);

test('bajar el plan por debajo del uso no desactiva a nadie y solo bloquea las altas', function () {
    Notification::fake();
    $municipalidad = municipalidadConLimite(10);
    $desactivado = usoDeTresUsuarios($municipalidad);
    $activosAntes = User::query()->whereNull('desactivado_en')->pluck('id')->sort()->values()->all();

    $municipalidad->plan->update(['max_usuarios' => 1]);

    expect(User::query()->whereNull('desactivado_en')->pluck('id')->sort()->values()->all())->toBe($activosAntes)
        ->and(Invitacion::query()->where('estado', 'pendiente')->count())->toBe(2)
        ->and(erroresDelLimite(fn () => crearUsuarioDePrueba($municipalidad)))->toHaveKey('plan')
        ->and(erroresDelLimite(fn () => app(ReactivarUsuario::class)->ejecutar($desactivado)))->toHaveKey('plan');
    Notification::assertNothingSent();
});

test('crear y reactivar bloquean con FOR UPDATE la fila de la municipalidad dentro de su transacción', function (Closure $alta) {
    Notification::fake();
    $municipalidad = municipalidadConLimite(10);
    $desactivado = usoDeTresUsuarios($municipalidad);
    $nivelPrevio = DB::transactionLevel();
    $bloqueos = [];

    DB::listen(function (QueryExecuted $consulta) use (&$bloqueos): void {
        if (str_contains(strtolower($consulta->sql), 'for update')) {
            $bloqueos[] = ['sql' => $consulta->sql, 'bindings' => $consulta->bindings, 'nivel' => DB::transactionLevel()];
        }
    });

    $alta($municipalidad, $desactivado);

    $bloqueoDeLaMunicipalidad = collect($bloqueos)->first(
        fn (array $bloqueo): bool => str_contains($bloqueo['sql'], 'from `municipalidades`')
            && in_array($municipalidad->id, $bloqueo['bindings'], true),
    );

    expect($bloqueoDeLaMunicipalidad)->not->toBeNull()
        ->and($bloqueoDeLaMunicipalidad['nivel'])->toBeGreaterThan($nivelPrevio)
        ->and(collect($bloqueos)->pluck('sql')->implode(' '))->not->toContain('convocatorias');
})->with([
    'CrearUsuarioDeMunicipalidad' => fn (Municipalidad $municipalidad, User $desactivado) => crearUsuarioDePrueba($municipalidad),
    'ReactivarUsuario' => fn (Municipalidad $municipalidad, User $desactivado) => app(ReactivarUsuario::class)->ejecutar($desactivado),
]);

/**
 * Las invitaciones pendientes de `usoDeTresUsuarios`: la vencida es la de `vence_en` menor.
 *
 * @return array{vigente: Invitacion, vencida: Invitacion}
 */
function pendientesDelUso(Municipalidad $municipalidad): array
{
    $pendientes = Invitacion::query()
        ->where('tenant_id', $municipalidad->id)
        ->where('estado', 'pendiente')
        ->orderBy('vence_en')
        ->get();

    return ['vencida' => $pendientes->first(), 'vigente' => $pendientes->last()];
}

test('al tope, reemitir una invitación vencida se rechaza con el límite; reemitir una vigente no cambia el total y procede', function (string $cual, bool $procede) {
    Notification::fake();
    $municipalidad = municipalidadConLimite(3);
    usoDeTresUsuarios($municipalidad);
    $invitacion = pendientesDelUso($municipalidad)[$cual];

    $errores = erroresDelLimite(fn () => app(ReemplazarInvitacion::class)->ejecutar(
        $municipalidad,
        $invitacion->email,
        $invitacion->nombre,
        $invitacion->rol,
    ));

    expect($errores === [])->toBe($procede)
        ->and($invitacion->refresh()->estado)->toBe($procede ? EstadoInvitacion::Reemplazada : EstadoInvitacion::Pendiente);

    if ($procede) {
        Notification::assertSentOnDemand(InvitacionRecibida::class);
    } else {
        expect($errores['plan'][0])->toBe(app(LimitesDelPlan::class)->motivoDeRechazo($municipalidad));
        Notification::assertNothingSent();
    }
})->with([
    'vencida' => ['vencida', false],
    'vigente' => ['vigente', true],
]);

test('bajo el límite, reemitir una invitación vencida procede', function () {
    Notification::fake();
    $municipalidad = municipalidadConLimite(4);
    usoDeTresUsuarios($municipalidad);
    $vencida = pendientesDelUso($municipalidad)['vencida'];

    app(ReemplazarInvitacion::class)->ejecutar($municipalidad, $vencida->email, $vencida->nombre, $vencida->rol);

    expect($vencida->refresh()->estado)->toBe(EstadoInvitacion::Reemplazada)
        ->and(app(LimitesDelPlan::class)->puedeCrearUsuario($municipalidad))->toBeFalse();
});

test('reemitir una vencida bloquea con FOR UPDATE la fila de la municipalidad; una vigente no la bloquea', function (string $cual, bool $bloquea) {
    Notification::fake();
    $municipalidad = municipalidadConLimite(10);
    usoDeTresUsuarios($municipalidad);
    $invitacion = pendientesDelUso($municipalidad)[$cual];
    $bloqueos = [];

    DB::listen(function (QueryExecuted $consulta) use (&$bloqueos): void {
        if (str_contains(strtolower($consulta->sql), 'for update')) {
            $bloqueos[] = $consulta->sql;
        }
    });

    app(ReemplazarInvitacion::class)->ejecutar($municipalidad, $invitacion->email, $invitacion->nombre, $invitacion->rol);

    expect(collect($bloqueos)->contains(fn (string $sql): bool => str_contains($sql, 'from `municipalidades`')))->toBe($bloquea);
})->with([
    'vencida' => ['vencida', true],
    'vigente' => ['vigente', false],
]);

test('al tope, RRHH y el Súper Admin no pueden reemitir una invitación vencida por HTTP: error en plan', function (string $actor) {
    Notification::fake();
    $superAdmin = superAdminConDobleFactor();
    $municipalidad = municipalidadConLimite(3);
    usoDeTresUsuarios($municipalidad);
    $vencida = pendientesDelUso($municipalidad)['vencida'];
    $rrhh = User::factory()->rrhh($municipalidad)->conDobleFactor()->create();
    app(MunicipalidadActual::class)->limpiar();

    $respuesta = $actor === 'rrhh'
        ? $this->actingAs($rrhh)->post("/{$municipalidad->slug}/rrhh/invitaciones/{$vencida->id}/reemitir")
        : $this->actingAs($superAdmin)->post(route('admin.municipalidades.invitaciones.store', $municipalidad));

    $respuesta->assertSessionHasErrors('plan');
    Notification::assertNothingSent();
})->with(['rrhh', 'super_admin']);
