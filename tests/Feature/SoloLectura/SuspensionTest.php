<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoMunicipalidad;
use App\Models\Auditoria;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T116–T119: acciones de estado, rutas de /admin, `solo.lectura` y login.

const MENSAJE_SUSPENDIDA = 'La municipalidad está suspendida: solo se permite consultar.';

// Genérico, como el del login (T119): no revela que la municipalidad fue dada de baja.
const AVISO_SESION_CERRADA = 'La sesión se cerró por seguridad. Es necesario volver a iniciar sesión.';

/**
 * Municipalidad con un RRHH (con doble factor) y un evaluador, para probar al personal.
 *
 * @return array{0: Municipalidad, 1: User, 2: User}
 */
function municipalidadConPersonal(): array
{
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());

    return [$municipalidad, $rrhh, $evaluador];
}

function cambiarEstadoComoSuperAdmin(User $superAdmin, Municipalidad $municipalidad, string $transicion): void
{
    test()->actingAs($superAdmin)
        ->post("/admin/municipalidades/{$municipalidad->slug}/{$transicion}")
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    app('auth')->forgetGuards();
}

/**
 * @return array{usuarios: int, invitaciones: int, auditorias: int}
 */
function conteoDeFilas(): array
{
    return consultarSinAislamiento(fn (): array => [
        'usuarios' => User::query()->count(),
        'invitaciones' => Invitacion::query()->count(),
        'auditorias' => Auditoria::query()->count(),
    ]);
}

test('suspendida: el personal consulta con aviso y toda escritura responde 403 con el mensaje', function () {
    [$municipalidad, $rrhh, $evaluador] = municipalidadConPersonal();
    $municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida])->save();
    $base = "/{$municipalidad->slug}/rrhh";

    $this->actingAs($rrhh)->get("{$base}/usuarios")
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->where('municipalidadEstado', 'suspendida'));
    $this->actingAs($rrhh)->get('/dashboard')->assertOk();
    $this->actingAs($rrhh)->get("{$base}/auditoria")->assertOk();

    $escrituras = [
        fn () => $this->actingAs($rrhh)->post("{$base}/usuarios", ['nombre' => 'Rosa Cárdenas', 'email' => 'rosa@muni.pe', 'rol' => 'evaluador']),
        fn () => $this->actingAs($rrhh)->patch("{$base}/usuarios/{$evaluador->id}", ['rol' => 'rrhh']),
        fn () => $this->actingAs($rrhh)->post("{$base}/usuarios/{$evaluador->id}/desactivar"),
        fn () => $this->actingAs($rrhh)->patch('/settings/profile', ['name' => 'Otro Nombre', 'email' => $rrhh->email]),
        fn () => $this->actingAs($evaluador)->patch('/settings/profile', ['name' => 'Otro Nombre', 'email' => $evaluador->email]),
    ];

    foreach ($escrituras as $escritura) {
        $escritura()->assertForbidden()->assertSee(MENSAJE_SUSPENDIDA);
    }

    expect($evaluador->fresh()->rol->value)->toBe('evaluador')
        ->and($evaluador->fresh()->desactivado_en)->toBeNull()
        ->and($rrhh->fresh()->name)->toBe($rrhh->name)
        ->and($municipalidad->fresh()->aceptaPostulaciones())->toBeFalse();
});

test('suspendida: una escritura de Inertia vuelve atrás con un toast de error y sin Inertia sigue el 403', function () {
    [$municipalidad, $rrhh, $evaluador] = municipalidadConPersonal();
    $municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida])->save();
    $base = "/{$municipalidad->slug}/rrhh";

    $this->actingAs($rrhh)
        ->withHeaders(['X-Inertia' => 'true'])
        ->from("{$base}/usuarios")
        ->post("{$base}/usuarios/{$evaluador->id}/desactivar")
        ->assertRedirect("{$base}/usuarios")
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => MENSAJE_SUSPENDIDA]);

    $this->actingAs($rrhh)
        ->withHeaders(['X-Inertia' => 'true'])
        ->from("{$base}/usuarios")
        ->patch("{$base}/usuarios/{$evaluador->id}", ['rol' => 'rrhh'])
        ->assertStatus(303)
        ->assertRedirect("{$base}/usuarios");

    $this->flushHeaders()
        ->actingAs($rrhh)
        ->post("{$base}/usuarios/{$evaluador->id}/desactivar")
        ->assertForbidden()
        ->assertSee(MENSAJE_SUSPENDIDA);

    expect($evaluador->fresh()->desactivado_en)->toBeNull()
        ->and($evaluador->fresh()->rol->value)->toBe('evaluador');
});

test('suspendida: login, logout, configuración y desafío del doble factor siguen permitidos', function () {
    $municipalidad = Municipalidad::factory()->suspendida()->create();
    $sinDobleFactor = crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->state(['email' => 'rrhh@muni.pe']));

    $this->post('/login', ['email' => 'rrhh@muni.pe', 'password' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($sinDobleFactor);

    $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
    $this->get(route('password.confirm'))->assertOk();
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors();
    $this->get(route('password.confirmation'))->assertOk();
    $this->get(route('security.edit'))->assertOk();
    $this->post(route('two-factor.enable'))->assertSessionHasNoErrors()->assertRedirect();
    $this->get(route('two-factor.qr-code'))->assertOk();

    $this->post('/logout')->assertRedirect();
    $this->assertGuest();

    // El desafío del doble factor al iniciar sesión.
    crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor()->state(['email' => 'otro@muni.pe']));
    $this->post('/login', ['email' => 'otro@muni.pe', 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->get(route('two-factor.login'))->assertOk();
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])->assertSessionHasNoErrors()->assertRedirect();
    $this->assertAuthenticated();
});

test('suspendida: el personal cambia su contraseña y gestiona sus passkeys, porque protegen su cuenta y no datos de la municipalidad', function () {
    [, $rrhh] = municipalidadConPersonal();
    Municipalidad::query()->whereKey($rrhh->tenant_id)->update(['estado' => EstadoMunicipalidad::Suspendida]);
    $passkey = Passkey::query()->forceCreate([
        'user_id' => $rrhh->id,
        'name' => 'Celular',
        'credential_id' => 'credencial-de-prueba',
        'credential' => [],
    ]);

    $this->actingAs($rrhh)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'clave-nueva-segura-2026',
            'password_confirmation' => 'clave-nueva-segura-2026',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('clave-nueva-segura-2026', $rrhh->fresh()->password))->toBeTrue();

    // Un registro con datos inválidos llega a la validación del paquete, no al 403 de solo lectura.
    $this->actingAs($rrhh)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('passkey.store'), [])
        ->assertStatus(302)
        ->assertSessionHasErrors();

    $this->actingAs($rrhh)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('passkey.destroy', $passkey))
        ->assertSessionHasNoErrors();

    expect(Passkey::query()->whereKey($passkey->id)->exists())->toBeFalse();
});

test('sin doble factor configurado, el personal sigue sin poder cambiar su contraseña ni registrar passkeys', function () {
    $municipalidad = Municipalidad::factory()->create();
    $sinDobleFactor = crearUsuarioGlobal(User::factory()->rrhh($municipalidad));

    $this->actingAs($sinDobleFactor)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'clave-nueva-segura-2026',
            'password_confirmation' => 'clave-nueva-segura-2026',
        ])
        ->assertRedirect(route('security.edit'));

    $this->actingAs($sinDobleFactor)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('passkey.store'), [])
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('password', $sinDobleFactor->fresh()->password))->toBeTrue();
});

test('cada patrón de las rutas exentas y de seguridad de la cuenta coincide con al menos una ruta registrada', function (string $clave) {
    $nombres = collect(Route::getRoutes()->getRoutes())->map(fn ($ruta) => $ruta->getName())->filter()->values();

    /** @var list<string> $patrones */
    $patrones = config("municas.{$clave}");

    $sinRuta = collect($patrones)
        ->reject(fn (string $patron): bool => $nombres->contains(fn (string $nombre): bool => Str::is($patron, $nombre)))
        ->values()
        ->all();

    expect($patrones)->toBeArray()->not->toBeEmpty()->and($sinRuta)->toBe([]);
})->with(['rutas_exentas', 'rutas_seguridad_de_cuenta']);

test('la sesión abierta pasa a solo lectura desde su siguiente petición y reactivar devuelve la edición con datos intactos', function () {
    [$municipalidad, $rrhh, $evaluador] = municipalidadConPersonal();
    $superAdmin = superAdminConDobleFactor();
    $base = "/{$municipalidad->slug}/rrhh";
    $antes = conteoDeFilas();

    $this->actingAs($rrhh)->get("{$base}/usuarios")->assertOk();

    cambiarEstadoComoSuperAdmin($superAdmin, $municipalidad, 'suspender');
    expect($municipalidad->fresh()->estado)->toBe(EstadoMunicipalidad::Suspendida)
        ->and($municipalidad->fresh()->suspendida_en)->not->toBeNull();

    $this->actingAs($rrhh)->post("{$base}/usuarios/{$evaluador->id}/desactivar")
        ->assertForbidden()
        ->assertSee(MENSAJE_SUSPENDIDA);

    cambiarEstadoComoSuperAdmin($superAdmin, $municipalidad, 'reactivar');
    expect($municipalidad->fresh()->estado)->toBe(EstadoMunicipalidad::Activa)
        ->and($municipalidad->fresh()->aceptaPostulaciones())->toBeTrue();

    $this->actingAs($rrhh)->get("{$base}/usuarios")
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->where('municipalidadEstado', 'activa'));
    $this->actingAs($rrhh)->post("{$base}/usuarios/{$evaluador->id}/desactivar")
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $despues = conteoDeFilas();

    expect($evaluador->fresh()->desactivado_en)->not->toBeNull()
        ->and($despues['usuarios'])->toBe($antes['usuarios'])
        ->and($despues['invitaciones'])->toBe($antes['invitaciones'])
        ->and($despues['auditorias'])->toBe($antes['auditorias'] + 3);
});

test('de baja con la sesión abierta: la siguiente petición cierra la sesión y lleva al login con un aviso genérico', function () {
    [$municipalidad, $rrhh] = municipalidadConPersonal();
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($rrhh)->get("/{$municipalidad->slug}/rrhh/usuarios")->assertOk();
    $this->app['auth']->forgetGuards();

    cambiarEstadoComoSuperAdmin($superAdmin, $municipalidad, 'baja');

    $this->actingAs($rrhh)
        ->get("/{$municipalidad->slug}/rrhh/usuarios")
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', AVISO_SESION_CERRADA);
    $this->assertGuest();
    $this->app['auth']->forgetGuards();

    $login = $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('auth/login')->where('status', AVISO_SESION_CERRADA));

    expect(Str::lower((string) json_encode($login->viewData('page')['props'], JSON_UNESCAPED_UNICODE)))->not->toContain('baja');
});

test('de baja: el personal no puede iniciar sesión y toda petición con la sesión ya abierta se rechaza', function () {
    [$municipalidad, $rrhh, $evaluador] = municipalidadConPersonal();
    $superAdmin = superAdminConDobleFactor();
    $antes = conteoDeFilas();

    cambiarEstadoComoSuperAdmin($superAdmin, $municipalidad, 'baja');
    $municipalidad->refresh();

    expect($municipalidad->estado)->toBe(EstadoMunicipalidad::DeBaja)
        ->and($municipalidad->dada_de_baja_en)->not->toBeNull()
        ->and($municipalidad->aceptaPostulaciones())->toBeFalse();

    foreach (['/dashboard', '/settings/profile', "/{$municipalidad->slug}/rrhh/usuarios"] as $ruta) {
        $this->actingAs($rrhh)->get($ruta)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->app['auth']->forgetGuards();
    }

    $this->actingAs($evaluador)->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
    $this->app['auth']->forgetGuards();

    $this->post('/login', ['email' => $rrhh->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $despues = conteoDeFilas();

    expect($despues['usuarios'])->toBe($antes['usuarios'])
        ->and($despues['invitaciones'])->toBe($antes['invitaciones'])
        ->and($despues['auditorias'])->toBe($antes['auditorias'] + 1);
});

test('la baja es definitiva y las transiciones inválidas se rechazan sin cambiar el estado', function (string $estadoInicial, string $transicion) {
    $municipalidad = Municipalidad::factory()->create(['estado' => $estadoInicial]);

    $this->actingAs(superAdminConDobleFactor())
        ->post("/admin/municipalidades/{$municipalidad->slug}/{$transicion}")
        ->assertSessionHasErrors('estado');

    expect($municipalidad->fresh()->estado->value)->toBe($estadoInicial)
        ->and(consultarSinAislamiento(fn (): int => Auditoria::query()->count()))->toBe(0);
})->with([
    'suspender una activa ya suspendida' => ['suspendida', 'suspender'],
    'reactivar una activa' => ['activa', 'reactivar'],
    'suspender una de baja' => ['de_baja', 'suspender'],
    'reactivar una de baja' => ['de_baja', 'reactivar'],
    'dar de baja una de baja' => ['de_baja', 'baja'],
]);

test('cada transición se audita con el tenant de la municipalidad afectada', function () {
    $municipalidad = Municipalidad::factory()->create();
    $superAdmin = superAdminConDobleFactor();

    foreach (['suspender', 'reactivar', 'baja'] as $transicion) {
        $this->actingAs($superAdmin)
            ->post("/admin/municipalidades/{$municipalidad->slug}/{$transicion}")
            ->assertSessionHasNoErrors();
    }

    $filas = consultarSinAislamiento(fn () => Auditoria::query()->orderBy('id')->get());

    expect($filas->pluck('accion')->all())->toBe(['municipalidad.suspendida', 'municipalidad.reactivada', 'municipalidad.dada_de_baja'])
        ->and($filas->pluck('tenant_id')->unique()->all())->toBe([$municipalidad->id])
        ->and($filas->pluck('actor_id')->unique()->all())->toBe([$superAdmin->id])
        ->and($filas->pluck('sujeto_id')->unique()->all())->toBe([$municipalidad->id]);
});

test('solo el Súper Admin cambia el estado de una municipalidad', function () {
    [$municipalidad, $rrhh] = municipalidadConPersonal();

    $this->actingAs($rrhh)->post("/admin/municipalidades/{$municipalidad->slug}/suspender")->assertForbidden();

    expect($municipalidad->fresh()->estado)->toBe(EstadoMunicipalidad::Activa);
});

// Rojo esperado hasta T345: la suspensión marca las convocatorias con la postulación en curso
// según la hora de la BD, para que RRHH pueda reabrirlas con una prórroga (FR-024, R-74).
test('al suspender, solo las convocatorias con la postulación en curso quedan afectadas por la suspensión', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $enCurso = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, plazosDePostulacion($ahora->subDay(), $ahora->addDays(3)));
    $publicadaYaIniciada = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->subHour(), $ahora->addDays(3)));
    $porIniciar = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada, plazosDePostulacion($ahora->addDay(), $ahora->addDays(5)));
    $yaCerrada = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, plazosDePostulacion($ahora->subDays(5), $ahora->subDay(), $ahora->addDays(2)));
    $cancelada = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Cancelada, plazosDePostulacion($ahora->subDay(), $ahora->addDays(3)));
    $deOtra = convocatoriaDelPortal(Municipalidad::factory()->create(), EstadoConvocatoria::EnPostulacion, plazosDePostulacion($ahora->subDay(), $ahora->addDays(3)));

    cambiarEstadoComoSuperAdmin(superAdminConDobleFactor(), $municipalidad, 'suspender');

    expect(convocatoriaFresca($enCurso)?->afectada_por_suspension)->toBeTrue()
        ->and(convocatoriaFresca($publicadaYaIniciada)?->afectada_por_suspension)->toBeTrue()
        ->and(convocatoriaFresca($porIniciar)?->afectada_por_suspension)->toBeFalse()
        ->and(convocatoriaFresca($yaCerrada)?->afectada_por_suspension)->toBeFalse()
        ->and(convocatoriaFresca($cancelada)?->afectada_por_suspension)->toBeFalse()
        ->and(convocatoriaFresca($deOtra)?->afectada_por_suspension)->toBeFalse();
});

test('reactivar no quita la marca de suspensión: la reapertura sigue disponible', function () {
    $municipalidad = Municipalidad::factory()->create();
    $ahora = horaDeLaBd();
    $enCurso = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion, plazosDePostulacion($ahora->subDay(), $ahora->addDays(3)));
    $superAdmin = superAdminConDobleFactor();

    cambiarEstadoComoSuperAdmin($superAdmin, $municipalidad, 'suspender');
    cambiarEstadoComoSuperAdmin($superAdmin, $municipalidad, 'reactivar');

    expect(convocatoriaFresca($enCurso)?->afectada_por_suspension)->toBeTrue();
});
