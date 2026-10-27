<?php

use App\Actions\Invitaciones\AceptarInvitacion;
use App\Actions\Invitaciones\EmitirInvitacion;
use App\Actions\Invitaciones\ReemplazarInvitacion;
use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Exceptions\InvitacionRechazadaException;
use App\Models\Auditoria;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\User;
use App\Notifications\InvitacionRecibida;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

const CORREO_INVITADO = 'ana.quispe@muni-ejemplo.pe';

const CONTRASENA_VALIDA = 'contrasena-segura-2026';

const MENSAJE_INVITACION_RECHAZADA = 'Invitación inválida, usada o vencida.';

const MENSAJE_CORREO_CON_CUENTA = 'Este correo ya tiene una cuenta en MuniCAS. Hace falta una nueva invitación con otro correo.';

afterEach(function () {
    Str::createRandomStringsNormally();
});

/**
 * Emite una invitación como el Súper Admin (contexto global) y devuelve la notificación
 * enviada, que es la única que conoce el token en claro.
 *
 * @return array{0: Invitacion, 1: InvitacionRecibida}
 */
function emitirInvitacionDePrueba(Municipalidad $municipalidad, string $email = CORREO_INVITADO, bool $reemplazar = false): array
{
    Notification::fake();
    $accion = $reemplazar ? app(ReemplazarInvitacion::class) : app(EmitirInvitacion::class);

    $invitacion = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Invitacion => $accion->ejecutar($municipalidad, $email, 'Ana Quispe', Rol::Rrhh),
    );

    $enviada = null;
    Notification::assertSentOnDemand(InvitacionRecibida::class, function (InvitacionRecibida $notificacion) use (&$enviada): bool {
        $enviada = $notificacion;

        return true;
    });

    return [$invitacion, $enviada];
}

/**
 * Acepta la invitación y limpia la municipalidad actual, como al terminar la petición.
 */
function aceptarInvitacionDePrueba(string $token, string $password = CONTRASENA_VALIDA): User
{
    try {
        return app(AceptarInvitacion::class)->ejecutar($token, $password);
    } finally {
        app(MunicipalidadActual::class)->limpiar();
    }
}

function invitacionActual(Invitacion $invitacion): Invitacion
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Invitacion => Invitacion::query()->findOrFail($invitacion->id),
    );
}

/**
 * @return Collection<int, User>
 */
function cuentasConCorreo(string $email): Collection
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Collection => User::query()->where('email', $email)->get(),
    );
}

/**
 * @return Collection<int, Auditoria>
 */
function auditoriasDeAccion(string $accion): Collection
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Collection => Auditoria::query()->where('accion', $accion)->get(),
    );
}

/**
 * Fija el vencimiento relativo a la hora de MySQL: travelTo() no cambia el reloj de la BD.
 */
function vencerSegunMySql(Invitacion $invitacion, string $intervalo): void
{
    DB::update("UPDATE invitaciones SET vence_en = CURRENT_TIMESTAMP(6) {$intervalo} WHERE id = ?", [$invitacion->id]);
}

// --- Acción AceptarInvitacion (verde desde T044) ---

test('aceptar crea la cuenta RRHH en la municipalidad de la invitación, la marca usada y audita', function () {
    $municipalidad = Municipalidad::factory()->create();
    [$invitacion, $notificacion] = emitirInvitacionDePrueba($municipalidad);

    $usuario = aceptarInvitacionDePrueba($notificacion->token);

    $cuentas = cuentasConCorreo(CORREO_INVITADO);
    expect($cuentas)->toHaveCount(1)
        ->and($cuentas->first()->is($usuario))->toBeTrue()
        ->and($usuario->rol)->toBe(Rol::Rrhh)
        ->and($usuario->tenant_id)->toBe($municipalidad->id)
        ->and($usuario->name)->toBe('Ana Quispe')
        ->and($usuario->email_verified_at)->not->toBeNull()
        ->and(Hash::check(CONTRASENA_VALIDA, $usuario->password))->toBeTrue();

    $consumida = invitacionActual($invitacion);
    expect($consumida->estado)->toBe(EstadoInvitacion::Usada)
        ->and($consumida->usada_en)->not->toBeNull();

    $auditorias = auditoriasDeAccion('invitacion.usada');
    expect($auditorias)->toHaveCount(1)
        ->and($auditorias->first()->tenant_id)->toBe($municipalidad->id)
        ->and($auditorias->first()->sujeto_id)->toBe($invitacion->id)
        ->and($auditorias->first()->actor_id)->toBe($usuario->id);
});

test('el segundo uso del mismo token no crea otra cuenta: su UPDATE condicional ya no cambia nada', function () {
    [$invitacion, $notificacion] = emitirInvitacionDePrueba(Municipalidad::factory()->create());

    $consumos = 0;
    DB::listen(function (QueryExecuted $consulta) use (&$consumos): void {
        if (Str::startsWith(Str::lower(ltrim($consulta->sql)), 'update invitaciones')) {
            $consumos++;
        }
    });

    aceptarInvitacionDePrueba($notificacion->token);
    $usadaEn = invitacionActual($invitacion)->usada_en;

    expect(fn () => aceptarInvitacionDePrueba($notificacion->token, 'otra-contrasena-segura'))
        ->toThrow(InvitacionRechazadaException::class, MENSAJE_INVITACION_RECHAZADA);

    $cuentas = cuentasConCorreo(CORREO_INVITADO);
    expect($consumos)->toBe(2)
        ->and($cuentas)->toHaveCount(1)
        ->and(Hash::check(CONTRASENA_VALIDA, $cuentas->first()->password))->toBeTrue()
        ->and(invitacionActual($invitacion)->usada_en?->format('Y-m-d H:i:s.u'))->toBe($usadaEn?->format('Y-m-d H:i:s.u'))
        ->and(auditoriasDeAccion('invitacion.usada'))->toHaveCount(1);
});

test('una invitación vencida según la hora de MySQL se rechaza con el mensaje neutro sin crear cuenta', function () {
    [$invitacion, $notificacion] = emitirInvitacionDePrueba(Municipalidad::factory()->create());
    vencerSegunMySql($invitacion, '- INTERVAL 1 SECOND');

    expect(fn () => aceptarInvitacionDePrueba($notificacion->token))
        ->toThrow(InvitacionRechazadaException::class, MENSAJE_INVITACION_RECHAZADA);

    expect(invitacionActual($invitacion)->estado)->toBe(EstadoInvitacion::Pendiente)
        ->and(cuentasConCorreo(CORREO_INVITADO))->toHaveCount(0);
});

test('un segundo antes del vencimiento según la hora de MySQL todavía se acepta', function () {
    [$invitacion, $notificacion] = emitirInvitacionDePrueba(Municipalidad::factory()->create());
    vencerSegunMySql($invitacion, '+ INTERVAL 1 SECOND');

    aceptarInvitacionDePrueba($notificacion->token);

    expect(invitacionActual($invitacion)->estado)->toBe(EstadoInvitacion::Usada)
        ->and(cuentasConCorreo(CORREO_INVITADO))->toHaveCount(1);
});

test('la emisión fija el vencimiento con la hora de MySQL más los días configurados', function () {
    [$invitacion] = emitirInvitacionDePrueba(Municipalidad::factory()->create());

    $diferencia = DB::selectOne(
        'SELECT TIMESTAMPDIFF(SECOND, CURRENT_TIMESTAMP(6), vence_en) AS segundos FROM invitaciones WHERE id = ?',
        [$invitacion->id],
    );
    $esperados = config('municas.invitacion_dias') * 86400;

    expect((int) $diferencia->segundos)->toBeBetween($esperados - 5, $esperados);
});

test('reemitir marca la anterior reemplazada: su token se rechaza y el nuevo funciona', function () {
    $municipalidad = Municipalidad::factory()->create();
    [$anterior, $notificacionAnterior] = emitirInvitacionDePrueba($municipalidad);
    [$nueva, $notificacionNueva] = emitirInvitacionDePrueba($municipalidad, reemplazar: true);

    expect(invitacionActual($anterior)->estado)->toBe(EstadoInvitacion::Reemplazada)
        ->and(invitacionActual($nueva)->estado)->toBe(EstadoInvitacion::Pendiente)
        ->and($nueva->tenant_id)->toBe($municipalidad->id)
        ->and($notificacionNueva->token)->not->toBe($notificacionAnterior->token);

    expect(fn () => aceptarInvitacionDePrueba($notificacionAnterior->token))
        ->toThrow(InvitacionRechazadaException::class, MENSAJE_INVITACION_RECHAZADA);
    expect(cuentasConCorreo(CORREO_INVITADO))->toHaveCount(0);

    aceptarInvitacionDePrueba($notificacionNueva->token);

    expect(cuentasConCorreo(CORREO_INVITADO))->toHaveCount(1);
});

test('un token desconocido recibe el mismo mensaje neutro', function () {
    emitirInvitacionDePrueba(Municipalidad::factory()->create());

    expect(fn () => aceptarInvitacionDePrueba(Str::random(64)))
        ->toThrow(InvitacionRechazadaException::class, MENSAJE_INVITACION_RECHAZADA);

    expect(cuentasConCorreo(CORREO_INVITADO))->toHaveCount(0);
});

test('si el correo ya tiene cuenta, la aceptación hace rollback y la invitación sigue pendiente', function () {
    [$invitacion, $notificacion] = emitirInvitacionDePrueba(Municipalidad::factory()->create());
    $postulante = crearUsuarioGlobal(User::factory()->postulante()->state(['email' => CORREO_INVITADO]));

    expect(fn () => aceptarInvitacionDePrueba($notificacion->token))
        ->toThrow(InvitacionRechazadaException::class, MENSAJE_CORREO_CON_CUENTA);

    $pendiente = invitacionActual($invitacion);
    $cuentas = cuentasConCorreo(CORREO_INVITADO);
    expect($pendiente->estado)->toBe(EstadoInvitacion::Pendiente)
        ->and($pendiente->usada_en)->toBeNull()
        ->and($cuentas)->toHaveCount(1)
        ->and($cuentas->first()->rol)->toBe(Rol::Postulante)
        ->and($cuentas->first()->password)->toBe($postulante->password)
        ->and(auditoriasDeAccion('invitacion.usada'))->toHaveCount(0);
});

test('el correo de invitación lleva el enlace con el token, la municipalidad y el rol', function () {
    $municipalidad = Municipalidad::factory()->create();
    [, $notificacion] = emitirInvitacionDePrueba($municipalidad);

    $correo = $notificacion->toMail(new AnonymousNotifiable);
    $texto = implode(' ', [...$correo->introLines, ...$correo->outroLines]);

    expect($notificacion->tenantId)->toBe($municipalidad->id)
        ->and($notificacion->token)->toHaveLength(64)
        ->and($correo->actionUrl)->toEndWith("/invitaciones/{$notificacion->token}")
        ->and($texto)->toContain($municipalidad->razon_social)
        ->and($texto)->toContain(Rol::Rrhh->etiqueta())
        ->and($texto)->toContain((string) config('municas.invitacion_dias'));
});

test('el token en claro solo viaja en el correo: no se guarda en la BD ni aparece en cola, auditoría ni logs', function () {
    $token = Str::repeat('k', 32).Str::repeat('Z', 32);
    Str::createRandomStringsUsing(fn (int $longitud): string => $longitud === 64 ? $token : substr(bin2hex(random_bytes($longitud)), 0, $longitud));
    config(['queue.default' => 'database']);

    $mensajes = [];
    Event::listen(MessageLogged::class, function (MessageLogged $registro) use (&$mensajes): void {
        $mensajes[] = $registro->message.' '.json_encode($registro->context);
    });

    $municipalidad = Municipalidad::factory()->create();
    $invitacion = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): Invitacion => app(EmitirInvitacion::class)->ejecutar($municipalidad, CORREO_INVITADO, 'Ana Quispe', Rol::Rrhh),
    );
    Str::createRandomStringsNormally();

    $cargas = DB::table('jobs')->pluck('payload');
    expect(invitacionActual($invitacion)->token_hash)->toBe(hash('sha256', $token))
        ->and($cargas)->toHaveCount(1)
        ->and($cargas->first())->not->toContain($token);

    aceptarInvitacionDePrueba($token);
    expect(fn () => aceptarInvitacionDePrueba($token))->toThrow(InvitacionRechazadaException::class);

    $detalles = app(MunicipalidadActual::class)->sinAislamiento(
        fn () => Auditoria::query()->pluck('detalle')->map(fn (?array $detalle): string => (string) json_encode($detalle)),
    );
    expect($detalles->implode(' '))->not->toContain($token)
        ->and(implode(' ', $mensajes))->not->toContain($token);
});

// --- Ruta POST /invitaciones/{token} (rojo esperado hasta T052) ---

test('POST de aceptación inicia sesión y lleva a configurar el doble factor', function () {
    [, $notificacion] = emitirInvitacionDePrueba(Municipalidad::factory()->create());

    $respuesta = $this->post("/invitaciones/{$notificacion->token}", [
        'password' => CONTRASENA_VALIDA,
        'password_confirmation' => CONTRASENA_VALIDA,
    ]);
    app(MunicipalidadActual::class)->limpiar();

    $respuesta->assertRedirect(route('security.edit'));
    $this->assertAuthenticatedAs(cuentasConCorreo(CORREO_INVITADO)->firstOrFail());
});

test('POST de aceptación ignora el correo enviado en la petición', function () {
    [, $notificacion] = emitirInvitacionDePrueba(Municipalidad::factory()->create());

    $this->post("/invitaciones/{$notificacion->token}", [
        'email' => 'intruso@ejemplo.pe',
        'password' => CONTRASENA_VALIDA,
        'password_confirmation' => CONTRASENA_VALIDA,
    ]);
    app(MunicipalidadActual::class)->limpiar();

    expect(cuentasConCorreo(CORREO_INVITADO))->toHaveCount(1)
        ->and(cuentasConCorreo('intruso@ejemplo.pe'))->toHaveCount(0);
});

test('POST de aceptación exige una contraseña de al menos 12 caracteres confirmada', function () {
    [$invitacion, $notificacion] = emitirInvitacionDePrueba(Municipalidad::factory()->create());

    $this->post("/invitaciones/{$notificacion->token}", [
        'password' => 'corta-123',
        'password_confirmation' => 'corta-123',
    ])->assertSessionHasErrors('password');

    $this->assertGuest();
    expect(invitacionActual($invitacion)->estado)->toBe(EstadoInvitacion::Pendiente)
        ->and(cuentasConCorreo(CORREO_INVITADO))->toHaveCount(0);
});
