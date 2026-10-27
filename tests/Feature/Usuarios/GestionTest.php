<?php

use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\InvitacionRecibida;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/**
 * Municipalidad con cupo de sobra para que el límite del plan no interfiera (eso lo cubre
 * LimitesDelPlanTest).
 */
function municipalidadDeGestion(): Municipalidad
{
    return Municipalidad::factory()->create(['plan_id' => Plan::factory()->create(['max_usuarios' => 20])->id]);
}

function rrhhDeGestion(Municipalidad $municipalidad): User
{
    return crearUsuarioGlobal(User::factory()->rrhh($municipalidad)->conDobleFactor());
}

/**
 * Lee sin aislamiento como al terminar la petición: el servicio `scoped` MunicipalidadActual
 * conserva en la prueba el tenant que fijó la última petición, y con él el scope filtraría.
 *
 * @template TResultado
 *
 * @param  Closure(): TResultado  $consulta
 * @return TResultado
 */
function fueraDeLaPeticion(Closure $consulta): mixed
{
    app(MunicipalidadActual::class)->limpiar();

    return app(MunicipalidadActual::class)->sinAislamiento($consulta);
}

/**
 * Relee el usuario de la BD, como lo hace el proveedor de usuarios en cada petición.
 */
function usuarioDeGestion(User $usuario): User
{
    return fueraDeLaPeticion(
        fn (): User => User::query()->findOrFail($usuario->id),
    );
}

/**
 * @return Collection<int, Invitacion>
 */
function invitacionesDeGestion(Municipalidad $municipalidad): Collection
{
    return fueraDeLaPeticion(
        fn (): Collection => Invitacion::query()->where('tenant_id', $municipalidad->id)->orderBy('id')->get(),
    );
}

/**
 * @param  array<string, mixed>  $atributos
 */
function invitacionDeGestion(Municipalidad $municipalidad, array $atributos = []): Invitacion
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Invitacion => Invitacion::factory()->create(['tenant_id' => $municipalidad->id, ...$atributos]),
    );
}

/**
 * @return Collection<int, Auditoria>
 */
function auditoriasDeGestion(string $accion): Collection
{
    return fueraDeLaPeticion(
        fn (): Collection => Auditoria::query()->where('accion', $accion)->get(),
    );
}

/**
 * Cuerpo de la página 404 sin `url` (que refleja la ruta pedida): debe ser idéntico para un
 * recurso inexistente y para uno de otra municipalidad (FR-015, SC-002).
 *
 * @return array<string, mixed>
 */
function noEncontradoDeGestion(TestResponse $respuesta): array
{
    $respuesta->assertNotFound()->assertInertia(fn ($pagina) => $pagina->component('errors/no-encontrado'));

    return Arr::except($respuesta->viewData('page'), ['url']);
}

dataset('roles_no_invitables', ['super_admin', 'postulante', 'jefe']);

dataset('acciones_sobre_un_usuario', [
    'cambiar rol' => ['patch', '', ['rol' => 'rrhh']],
    'desactivar' => ['post', '/desactivar', []],
    'reactivar' => ['post', '/reactivar', []],
]);

test('RRHH crea un usuario: queda una invitación pendiente de su municipalidad y se envía InvitacionRecibida', function () {
    Notification::fake();
    $municipalidad = municipalidadDeGestion();

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->post("/{$municipalidad->slug}/rrhh/usuarios", [
            'nombre' => 'Rosa Cárdenas',
            'email' => '  Rosa.Cardenas@Muni.pe ',
            'rol' => 'evaluador',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $invitacion = invitacionesDeGestion($municipalidad)->sole();
    expect($invitacion->tenant_id)->toBe($municipalidad->id)
        ->and($invitacion->email)->toBe('rosa.cardenas@muni.pe')
        ->and($invitacion->nombre)->toBe('Rosa Cárdenas')
        ->and($invitacion->rol)->toBe(Rol::Evaluador)
        ->and($invitacion->estado)->toBe(EstadoInvitacion::Pendiente);
    Notification::assertSentOnDemand(
        InvitacionRecibida::class,
        fn (InvitacionRecibida $notificacion, array $canales, AnonymousNotifiable $destino): bool => $destino->routes['mail'] === 'rosa.cardenas@muni.pe'
            && $notificacion->tenantId === $municipalidad->id,
    );
});

test('un rol fuera de rrhh y evaluador se rechaza y no se crea la invitación', function (string $rol) {
    Notification::fake();
    $municipalidad = municipalidadDeGestion();

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->post("/{$municipalidad->slug}/rrhh/usuarios", ['nombre' => 'Rosa Cárdenas', 'email' => 'rosa@muni.pe', 'rol' => $rol])
        ->assertSessionHasErrors('rol');

    expect(invitacionesDeGestion($municipalidad))->toBeEmpty();
    Notification::assertNothingSent();
})->with('roles_no_invitables');

test('un correo con invitación pendiente vigente en otra municipalidad se rechaza', function () {
    Notification::fake();
    $municipalidad = municipalidadDeGestion();
    invitacionDeGestion(municipalidadDeGestion(), ['email' => 'rosa@muni.pe']);

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->post("/{$municipalidad->slug}/rrhh/usuarios", ['nombre' => 'Rosa Cárdenas', 'email' => 'rosa@muni.pe', 'rol' => 'evaluador'])
        ->assertSessionHasErrors('email');

    expect(invitacionesDeGestion($municipalidad))->toBeEmpty();
    Notification::assertNothingSent();
});

test('al activar la invitación la cuenta queda solo en la municipalidad que la creó', function () {
    Notification::fake();
    $municipalidad = municipalidadDeGestion();

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->post("/{$municipalidad->slug}/rrhh/usuarios", ['nombre' => 'Rosa Cárdenas', 'email' => 'rosa@muni.pe', 'rol' => 'evaluador'])
        ->assertSessionHasNoErrors();

    $token = null;
    Notification::assertSentOnDemand(InvitacionRecibida::class, function (InvitacionRecibida $notificacion) use (&$token): bool {
        $token = $notificacion->token;

        return true;
    });

    auth()->guard('web')->logout();
    app(MunicipalidadActual::class)->limpiar();

    $this->post(route('invitaciones.store', ['token' => $token]), [
        'password' => 'contrasena-segura-2026',
        'password_confirmation' => 'contrasena-segura-2026',
    ])->assertSessionHasNoErrors();

    $cuentas = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Collection => User::query()->where('email', 'rosa@muni.pe')->get(),
    );
    expect($cuentas)->toHaveCount(1)
        ->and($cuentas->sole()->tenant_id)->toBe($municipalidad->id)
        ->and($cuentas->sole()->rol)->toBe(Rol::Evaluador);
});

test('desactivar fija desactivado_en, audita usuario.desactivado y expulsa al afectado en cualquier ruta autenticada', function () {
    $municipalidad = municipalidadDeGestion();
    $rrhh = rrhhDeGestion($municipalidad);
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());

    $this->actingAs($rrhh)
        ->post("/{$municipalidad->slug}/rrhh/usuarios/{$evaluador->id}/desactivar")
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(usuarioDeGestion($evaluador)->desactivado_en)->not->toBeNull();
    $auditoria = auditoriasDeGestion('usuario.desactivado')->sole();
    expect($auditoria->tenant_id)->toBe($municipalidad->id)
        ->and($auditoria->actor_id)->toBe($rrhh->id)
        ->and($auditoria->sujeto_id)->toBe($evaluador->id);

    foreach (['/dashboard', '/settings/profile', "/{$municipalidad->slug}/rrhh/usuarios"] as $ruta) {
        $this->actingAs(usuarioDeGestion($evaluador))
            ->get($ruta)
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
});

test('reactivar devuelve el acceso a un usuario desactivado y lo audita', function () {
    $municipalidad = municipalidadDeGestion();
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->desactivado());

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->post("/{$municipalidad->slug}/rrhh/usuarios/{$evaluador->id}/reactivar")
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(usuarioDeGestion($evaluador)->desactivado_en)->toBeNull()
        ->and(auditoriasDeGestion('usuario.reactivado'))->toHaveCount(1);
});

test('cambiar el rol de un evaluador a rrhh lo guarda y audita usuario.rol_cambiado', function () {
    $municipalidad = municipalidadDeGestion();
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad));

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->patch("/{$municipalidad->slug}/rrhh/usuarios/{$evaluador->id}", ['rol' => 'rrhh'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(usuarioDeGestion($evaluador)->rol)->toBe(Rol::Rrhh);
    $auditoria = auditoriasDeGestion('usuario.rol_cambiado')->sole();
    expect($auditoria->sujeto_id)->toBe($evaluador->id)
        ->and($auditoria->detalle)->toMatchArray(['antes' => 'evaluador', 'despues' => 'rrhh']);
});

test('cambiar el rol a uno fuera de rrhh y evaluador se rechaza', function (string $rol) {
    $municipalidad = municipalidadDeGestion();
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad));

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->patch("/{$municipalidad->slug}/rrhh/usuarios/{$evaluador->id}", ['rol' => $rol])
        ->assertSessionHasErrors('rol');

    expect(usuarioDeGestion($evaluador)->rol)->toBe(Rol::Evaluador);
})->with('roles_no_invitables');

test('reemitir una invitación pendiente, vigente o vencida, la reemplaza por otra con los mismos datos', function (bool $vencida) {
    Notification::fake();
    $municipalidad = municipalidadDeGestion();
    $anterior = invitacionDeGestion($municipalidad, ['email' => 'rosa@muni.pe', 'nombre' => 'Rosa Cárdenas', 'rol' => Rol::Evaluador]);

    if ($vencida) {
        DB::update('UPDATE invitaciones SET vence_en = CURRENT_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE id = ?', [$anterior->id]);
    }

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->post("/{$municipalidad->slug}/rrhh/invitaciones/{$anterior->id}/reemitir")
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $invitaciones = invitacionesDeGestion($municipalidad);
    expect($invitaciones->pluck('estado')->all())->toBe([EstadoInvitacion::Reemplazada, EstadoInvitacion::Pendiente])
        ->and($invitaciones->last()->only(['email', 'nombre']))->toBe(['email' => 'rosa@muni.pe', 'nombre' => 'Rosa Cárdenas'])
        ->and($invitaciones->last()->rol)->toBe(Rol::Evaluador);
    Notification::assertSentOnDemand(InvitacionRecibida::class);
})->with(['vigente' => false, 'vencida' => true]);

test('una invitación usada o reemplazada no se reemite', function (string $estado) {
    Notification::fake();
    $municipalidad = municipalidadDeGestion();
    $invitacion = invitacionDeGestion($municipalidad, ['estado' => $estado]);

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->post("/{$municipalidad->slug}/rrhh/invitaciones/{$invitacion->id}/reemitir")
        ->assertSessionHasErrors('invitacion');

    expect(invitacionesDeGestion($municipalidad))->toHaveCount(1);
    Notification::assertNothingSent();
})->with(['usada', 'reemplazada']);

test('un evaluador no gestiona usuarios: cada acción responde 403', function () {
    Notification::fake();
    $municipalidad = municipalidadDeGestion();
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $otro = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->desactivado());
    $invitacion = invitacionDeGestion($municipalidad);
    $base = "/{$municipalidad->slug}/rrhh";

    $this->actingAs($evaluador)->post("{$base}/usuarios", ['nombre' => 'Rosa', 'email' => 'rosa@muni.pe', 'rol' => 'evaluador'])->assertForbidden();
    $this->actingAs($evaluador)->patch("{$base}/usuarios/{$otro->id}", ['rol' => 'rrhh'])->assertForbidden();
    $this->actingAs($evaluador)->post("{$base}/usuarios/{$otro->id}/desactivar")->assertForbidden();
    $this->actingAs($evaluador)->post("{$base}/usuarios/{$otro->id}/reactivar")->assertForbidden();
    $this->actingAs($evaluador)->post("{$base}/invitaciones/{$invitacion->id}/reemitir")->assertForbidden();

    expect(invitacionesDeGestion($municipalidad))->toHaveCount(1)
        ->and(usuarioDeGestion($otro)->rol)->toBe(Rol::Evaluador)
        ->and(usuarioDeGestion($otro)->desactivado_en)->not->toBeNull();
    Notification::assertNothingSent();
});

test('cada acción sobre un usuario de otra municipalidad da el mismo 404 que un usuario inexistente', function (string $metodo, string $sufijo, array $datos) {
    $propia = municipalidadDeGestion();
    $rrhh = rrhhDeGestion($propia);
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador(municipalidadDeGestion())->desactivado());
    $base = "/{$propia->slug}/rrhh/usuarios";

    $deOtraMunicipalidad = $this->actingAs($rrhh)->{$metodo}("{$base}/{$ajeno->id}{$sufijo}", $datos);
    $inexistente = $this->actingAs($rrhh)->{$metodo}("{$base}/999999{$sufijo}", $datos);

    expect(noEncontradoDeGestion($deOtraMunicipalidad))->toBe(noEncontradoDeGestion($inexistente))
        ->and(usuarioDeGestion($ajeno)->rol)->toBe(Rol::Evaluador)
        ->and(usuarioDeGestion($ajeno)->desactivado_en)->not->toBeNull();
})->with('acciones_sobre_un_usuario');

test('reemitir una invitación de otra municipalidad da el mismo 404 que una inexistente', function () {
    Notification::fake();
    $propia = municipalidadDeGestion();
    $ajena = municipalidadDeGestion();
    $rrhh = rrhhDeGestion($propia);
    $invitacionAjena = invitacionDeGestion($ajena);

    $deOtraMunicipalidad = $this->actingAs($rrhh)->post("/{$propia->slug}/rrhh/invitaciones/{$invitacionAjena->id}/reemitir");
    $inexistente = $this->actingAs($rrhh)->post("/{$propia->slug}/rrhh/invitaciones/999999/reemitir");

    expect(noEncontradoDeGestion($deOtraMunicipalidad))->toBe(noEncontradoDeGestion($inexistente))
        ->and(invitacionesDeGestion($ajena)->sole()->estado)->toBe(EstadoInvitacion::Pendiente);
    Notification::assertNothingSent();
});

test('el listado muestra solo las invitaciones pendientes del tenant, marca las vencidas y el uso del plan', function () {
    $municipalidad = Municipalidad::factory()->create(['plan_id' => Plan::factory()->create(['max_usuarios' => 5])->id]);
    $rrhh = rrhhDeGestion($municipalidad);
    invitacionDeGestion($municipalidad, ['email' => 'vigente@muni.pe']);
    $vencida = invitacionDeGestion($municipalidad, ['email' => 'vencida@muni.pe']);
    DB::update('UPDATE invitaciones SET vence_en = CURRENT_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE id = ?', [$vencida->id]);
    invitacionDeGestion($municipalidad, ['estado' => 'usada']);
    invitacionDeGestion(municipalidadDeGestion(), ['email' => 'ajena@muni.pe']);

    $this->actingAs($rrhh)
        ->get("/{$municipalidad->slug}/rrhh/usuarios")
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->component('rrhh/usuarios/index')
            ->where('usuarioActualId', $rrhh->id)
            ->where('limite', ['maximo' => 5, 'en_uso' => 2, 'puede_crear' => true])
            ->has('invitaciones', 2)
            ->where('invitaciones', fn ($invitaciones) => collect($invitaciones)->mapWithKeys(
                fn (array $invitacion): array => [$invitacion['email'] => $invitacion['vencida']],
            )->sortKeys()->all() === ['vencida@muni.pe' => true, 'vigente@muni.pe' => false]));
});

test('la página para invitar muestra el uso del plan y los roles invitables; un evaluador no entra', function () {
    $municipalidad = municipalidadDeGestion();
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());

    $this->actingAs(rrhhDeGestion($municipalidad))
        ->get("/{$municipalidad->slug}/rrhh/usuarios/create")
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->component('rrhh/usuarios/create')
            ->where('limite.puede_crear', true)
            ->where('roles', [
                ['valor' => 'evaluador', 'etiqueta' => 'Evaluador'],
                ['valor' => 'rrhh', 'etiqueta' => 'Recursos Humanos'],
            ]));

    $this->actingAs($evaluador)
        ->get("/{$municipalidad->slug}/rrhh/usuarios/create")
        ->assertForbidden();
});
