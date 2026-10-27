<?php

use App\Enums\Rol;
use App\Listeners\RegistrarAutenticacionEnSesion;
use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\User;
use App\Notifications\DobleFactorRestablecido;
use App\Services\RelojDeBaseDeDatos;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;

function cuentaRestablecida(User $usuario): User
{
    return consultarSinAislamiento(fn (): User => User::query()->findOrFail($usuario->id));
}

function auditoriaDeRestablecimiento(User $usuario): ?Auditoria
{
    return consultarSinAislamiento(fn (): ?Auditoria => Auditoria::query()
        ->where('accion', 'doble_factor.restablecido')
        ->where('sujeto_id', $usuario->id)
        ->first());
}

function rrhhActivosDelTenantRestablecido(Municipalidad $municipalidad): int
{
    return consultarSinAislamiento(fn (): int => User::query()
        ->where('tenant_id', $municipalidad->id)
        ->where('rol', Rol::Rrhh)
        ->whereNull('desactivado_en')
        ->count());
}

/**
 * Comprueba el efecto completo de un restablecimiento sobre la cuenta afectada (FR-014b).
 */
function expectRestablecido(User $antes): void
{
    $despues = cuentaRestablecida($antes);

    expect($despues->two_factor_secret)->toBeNull()
        ->and($despues->two_factor_recovery_codes)->toBeNull()
        ->and($despues->two_factor_confirmed_at)->toBeNull()
        ->and($despues->sesiones_invalidadas_en)->not->toBeNull()
        ->and($despues->remember_token)->not->toBe($antes->remember_token)
        ->and($despues->rol)->toBe($antes->rol)
        ->and($despues->desactivado_en)->toBeNull();
}

dataset('personal_restablecible_por_rrhh', [
    'evaluador' => fn (Municipalidad $municipalidad): UserFactory => User::factory()->evaluador($municipalidad),
    'otro RRHH' => fn (Municipalidad $municipalidad): UserFactory => User::factory()->rrhh($municipalidad),
]);

test('RRHH restablece el doble factor del personal de su municipalidad', function (Closure $cuenta) {
    Notification::fake();
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());
    $afectado = crearUsuarioGlobal($cuenta($municipalidad)->conDobleFactor());
    $rrhhActivos = rrhhActivosDelTenantRestablecido($municipalidad);

    $this->actingAs($rrhh)
        ->post(route('rrhh.usuarios.restablecer-doble-factor', [$municipalidad, $afectado]))
        ->assertRedirect(route('rrhh.usuarios.index', $municipalidad));

    expectRestablecido($afectado);
    expect(auditoriaDeRestablecimiento($afectado))
        ->not->toBeNull()
        ->tenant_id->toBe($municipalidad->id)
        ->actor_id->toBe($rrhh->id)
        ->and(rrhhActivosDelTenantRestablecido($municipalidad))->toBe($rrhhActivos);
    Notification::assertSentTo($afectado, DobleFactorRestablecido::class,
        fn (DobleFactorRestablecido $aviso): bool => $aviso->tenantId === $municipalidad->id);
})->with('personal_restablecible_por_rrhh');

test('el Súper Admin restablece el doble factor de un RRHH y se audita con la municipalidad del afectado', function () {
    Notification::fake();
    $municipalidad = Municipalidad::factory()->create();
    $superAdmin = superAdminConDobleFactor();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());

    $this->actingAs($superAdmin)
        ->post(route('admin.usuarios.restablecer-doble-factor', $rrhh))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expectRestablecido($rrhh);
    expect(auditoriaDeRestablecimiento($rrhh))
        ->not->toBeNull()
        ->tenant_id->toBe($municipalidad->id)
        ->actor_id->toBe($superAdmin->id)
        ->and(rrhhActivosDelTenantRestablecido($municipalidad))->toBe(1);
    Notification::assertSentTo($rrhh, DobleFactorRestablecido::class,
        fn (DobleFactorRestablecido $aviso): bool => $aviso->tenantId === $municipalidad->id);
});

test('el Súper Admin restablece el doble factor de otro Súper Admin con auditoría y aviso globales', function () {
    Notification::fake();
    $superAdmin = superAdminConDobleFactor();
    $otro = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->post(route('admin.usuarios.restablecer-doble-factor', $otro))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expectRestablecido($otro);
    expect(auditoriaDeRestablecimiento($otro))
        ->not->toBeNull()
        ->tenant_id->toBeNull();
    Notification::assertSentTo($otro, DobleFactorRestablecido::class,
        fn (DobleFactorRestablecido $aviso): bool => $aviso->tenantId === null && $aviso->contextoGlobal);
});

test('RRHH no restablece su propio doble factor', function () {
    Notification::fake();
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());

    $this->actingAs($rrhh)
        ->post(route('rrhh.usuarios.restablecer-doble-factor', [$municipalidad, $rrhh]))
        ->assertForbidden();

    expect(cuentaRestablecida($rrhh)->two_factor_confirmed_at)->not->toBeNull();
    Notification::assertNothingSent();
});

test('el Súper Admin no restablece su propio doble factor', function () {
    Notification::fake();
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->post(route('admin.usuarios.restablecer-doble-factor', $superAdmin))
        ->assertForbidden();

    expect(cuentaRestablecida($superAdmin)->two_factor_confirmed_at)->not->toBeNull();
    Notification::assertNothingSent();
});

test('el Súper Admin no restablece el doble factor de un evaluador ni de un postulante', function () {
    $superAdmin = superAdminConDobleFactor();
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create())->conDobleFactor());
    $postulante = crearPostulante()->user;

    $this->actingAs($superAdmin)
        ->post(route('admin.usuarios.restablecer-doble-factor', $evaluador))
        ->assertForbidden();
    $this->actingAs($superAdmin)
        ->post(route('admin.usuarios.restablecer-doble-factor', $postulante))
        ->assertForbidden();

    expect(cuentaRestablecida($evaluador)->two_factor_confirmed_at)->not->toBeNull();
});

test('RRHH sobre un usuario de otra municipalidad recibe 404 y la cuenta no cambia', function () {
    $propia = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($propia)->conDobleFactor());
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador(Municipalidad::factory()->create())->conDobleFactor());

    $this->actingAs($rrhh)
        ->post(route('rrhh.usuarios.restablecer-doble-factor', [$propia, $ajeno]))
        ->assertNotFound();

    expect(cuentaRestablecida($ajeno)->two_factor_confirmed_at)->not->toBeNull();
});

test('la sesión abierta del afectado se expulsa en su siguiente petición y al volver a entrar debe configurar el doble factor', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $sesionDelEvaluador = [RegistrarAutenticacionEnSesion::CLAVE_DE_SESION => app(RelojDeBaseDeDatos::class)->ahora()->subMinute()->toISOString()];

    $this->actingAs($evaluador)->withSession($sesionDelEvaluador)->get(route('dashboard'))->assertOk();

    $this->actingAs($rrhh)->post(route('rrhh.usuarios.restablecer-doble-factor', [$municipalidad, $evaluador]));

    $this->actingAs(cuentaRestablecida($evaluador))->withSession($sesionDelEvaluador)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $evaluador->email, 'password' => 'password']);
    $this->assertAuthenticatedAs($evaluador);
    $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
});
