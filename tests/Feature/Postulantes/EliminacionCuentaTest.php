<?php

use App\Enums\EstadoSolicitud;
use App\Models\Auditoria;
use App\Models\CambioCorreo;
use App\Models\ExperienciaLaboral;
use App\Models\FormacionAcademica;
use App\Models\Postulante;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\User;
use App\Notifications\EliminacionCuentaResuelta;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

/**
 * @return Collection<int, Auditoria>
 */
function auditoriasDeEliminacion(?string $accion = null): Collection
{
    return consultarSinAislamiento(fn (): Collection => Auditoria::query()
        ->when($accion !== null, fn ($consulta) => $consulta->where('accion', $accion))
        ->get());
}

function cuentaDe(Postulante $postulante): User
{
    return consultarSinAislamiento(fn (): User => User::query()->findOrFail($postulante->user_id));
}

/**
 * Postulante con todo lo que la anonimización vacía o borra.
 */
function postulanteConDatos(): Postulante
{
    $postulante = crearPostulante(User::factory()->state(['email' => 'maria.quispe@correo.pe']), [
        'dni' => '45678912',
        'nombres' => 'María Quispe Huamán',
        'celular' => '987654321',
    ]);

    FormacionAcademica::factory()->count(2)->for($postulante)->create();
    ExperienciaLaboral::factory()->count(2)->for($postulante)->create();
    CambioCorreo::factory()->for($postulante->user)->create([
        'email_nuevo' => 'nuevo@correo.pe',
        'token_hash' => hash('sha256', 'token-pendiente'),
        'vence_en' => app(RelojDeBaseDeDatos::class)->ahora()->addHour(),
    ]);
    SolicitudCorreccionIdentidad::factory()->for($postulante)->create([
        'campo' => 'dni',
        'valor_actual' => '45678912',
        'valor_solicitado' => '45678921',
        'motivo' => 'Error de digitación.',
        'estado' => EstadoSolicitud::Rechazada,
    ]);

    return $postulante;
}

function solicitudDeEliminacion(Postulante $postulante): SolicitudEliminacionCuenta
{
    return SolicitudEliminacionCuenta::factory()->for($postulante)->create(['estado' => EstadoSolicitud::Pendiente]);
}

beforeEach(function () {
    Notification::fake();
});

test('solicitar la eliminación audita cuenta.eliminacion_solicitada con tenant_id nulo sin fallar por falta de contexto', function () {
    $postulante = crearPostulante();
    $this->withoutExceptionHandling();

    $this->actingAs($postulante->user)
        ->post('/postulante/perfil/eliminacion', ['motivo' => 'Ya no usaré la plataforma.'])
        ->assertRedirect();

    $auditoria = auditoriasDeEliminacion('cuenta.eliminacion_solicitada')->sole();

    expect(SolicitudEliminacionCuenta::query()->where('postulante_id', $postulante->id)->sole()->estado)->toBe(EstadoSolicitud::Pendiente)
        ->and($auditoria->tenant_id)->toBeNull()
        ->and($auditoria->actor_id)->toBe($postulante->user_id);
});

test('solo puede haber una solicitud pendiente por postulante', function () {
    $postulante = crearPostulante();
    solicitudDeEliminacion($postulante);

    $this->actingAs($postulante->user)
        ->postJson('/postulante/perfil/eliminacion', ['motivo' => 'Otra vez.'])
        ->assertUnprocessable();

    expect(SolicitudEliminacionCuenta::query()->where('postulante_id', $postulante->id)->count())->toBe(1);
});

test('en las rutas /postulante la relación Postulante->user se resuelve', function () {
    Route::middleware(['web', 'auth', 'rol:postulante', 'contexto.acotado'])
        ->get('postulante/prueba-relacion-usuario', fn (): string => (string) Postulante::query()->firstOrFail()->user->email);
    $postulante = crearPostulante(User::factory()->state(['email' => 'maria.quispe@correo.pe']));
    $this->withoutExceptionHandling();

    $this->actingAs($postulante->user)->get('/postulante/prueba-relacion-usuario')
        ->assertOk()
        ->assertSee('maria.quispe@correo.pe');
});

test('al aprobar, la cuenta se anonimiza y se borran formación, experiencia y cambios de correo', function () {
    $postulante = postulanteConDatos();
    $solicitud = solicitudDeEliminacion($postulante);

    $this->actingAs(superAdminConDobleFactor())
        ->patch("/admin/eliminaciones/{$solicitud->id}", ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $cuenta = cuentaDe($postulante);
    $anonimizado = Postulante::query()->findOrFail($postulante->id);

    expect($anonimizado)
        ->dni->toBeNull()
        ->nombres->toBeNull()
        ->celular->toBeNull()
        ->anonimizado_en->not->toBeNull()
        ->and($cuenta)
        ->email->toBeNull()
        ->name->toBe('Cuenta anonimizada')
        ->anonimizado_en->not->toBeNull()
        ->and(FormacionAcademica::query()->where('postulante_id', $postulante->id)->count())->toBe(0)
        ->and(ExperienciaLaboral::query()->where('postulante_id', $postulante->id)->count())->toBe(0)
        ->and(CambioCorreo::query()->where('user_id', $postulante->user_id)->count())->toBe(0)
        ->and($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Aprobada);
});

test('al aprobar se vacían los datos de sus correcciones de identidad y no los de otro postulante', function () {
    $postulante = postulanteConDatos();
    $otro = crearPostulante(datos: ['dni' => '11112222']);
    $ajena = SolicitudCorreccionIdentidad::factory()->for($otro)->create([
        'campo' => 'nombres',
        'valor_actual' => 'Juan Pérez',
        'valor_solicitado' => 'Juan Peres',
        'motivo' => 'Tilde.',
    ]);
    $ajenaAntes = $ajena->fresh()->toArray();

    $this->actingAs(superAdminConDobleFactor())
        ->patch('/admin/eliminaciones/'.solicitudDeEliminacion($postulante)->id, ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();

    $propia = SolicitudCorreccionIdentidad::query()->where('postulante_id', $postulante->id)->sole();

    expect($propia)
        ->valor_actual->toBeNull()
        ->valor_solicitado->toBeNull()
        ->motivo->toBeNull()
        ->datos_suprimidos_en->not->toBeNull()
        ->estado->toBe(EstadoSolicitud::Rechazada)
        ->and($ajena->fresh()->toArray())->toBe($ajenaAntes);
});

test('al aprobar se conservan las filas de users, postulantes, auditorías y solicitudes, y ninguna auditoría tiene el DNI completo', function () {
    $postulante = postulanteConDatos();

    $this->actingAs($postulante->user)->post('/postulante/perfil/eliminacion', ['motivo' => 'Ya no usaré la plataforma.']);
    $solicitud = SolicitudEliminacionCuenta::query()->where('postulante_id', $postulante->id)->sole();
    auth()->logout();

    $this->actingAs(superAdminConDobleFactor())
        ->patch("/admin/eliminaciones/{$solicitud->id}", ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();

    $auditorias = auditoriasDeEliminacion();

    expect(consultarSinAislamiento(fn (): bool => User::query()->whereKey($postulante->user_id)->exists()))->toBeTrue()
        ->and(Postulante::query()->whereKey($postulante->id)->exists())->toBeTrue()
        ->and(SolicitudEliminacionCuenta::query()->whereKey($solicitud->id)->exists())->toBeTrue()
        ->and(SolicitudCorreccionIdentidad::query()->where('postulante_id', $postulante->id)->count())->toBe(1)
        ->and($auditorias->pluck('accion')->all())->toContain('cuenta.eliminacion_aprobada')
        ->and($auditorias->map(fn (Auditoria $auditoria): string => (string) json_encode($auditoria->detalle))->implode(' '))->not->toContain('45678912');
});

test('al aprobar se audita cuenta.eliminacion_aprobada sin DNI ni correo y se avisa al correo anterior', function () {
    $postulante = postulanteConDatos();
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)
        ->patch('/admin/eliminaciones/'.solicitudDeEliminacion($postulante)->id, ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();

    $auditoria = auditoriasDeEliminacion('cuenta.eliminacion_aprobada')->sole();
    $detalle = (string) json_encode($auditoria->detalle);

    expect($auditoria->actor_id)->toBe($superAdmin->id)
        ->and($auditoria->tenant_id)->toBeNull()
        ->and($detalle)->not->toContain('45678912')->not->toContain('8912')->not->toContain('maria.quispe@correo.pe');
    Notification::assertSentOnDemand(
        EliminacionCuentaResuelta::class,
        fn (EliminacionCuentaResuelta $notificacion, array $canales, AnonymousNotifiable $destino): bool => $destino->routes['mail'] === 'maria.quispe@correo.pe',
    );
});

test('tras aprobar, el login con las credenciales anteriores falla y la sesión abierta es expulsada', function () {
    $postulante = postulanteConDatos();

    $this->actingAs(superAdminConDobleFactor())
        ->patch('/admin/eliminaciones/'.solicitudDeEliminacion($postulante)->id, ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();
    auth()->logout();

    $this->actingAs(cuentaDe($postulante))->get('/postulante/perfil')->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => 'maria.quispe@correo.pe', 'password' => 'password'])
        ->assertSessionHasErrors();
    $this->assertGuest();
});

test('tras aprobar, un ciudadano nuevo puede registrarse con el mismo DNI y el mismo correo', function () {
    $postulante = postulanteConDatos();

    $this->actingAs(superAdminConDobleFactor())
        ->patch('/admin/eliminaciones/'.solicitudDeEliminacion($postulante)->id, ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();
    auth()->logout();

    $this->post(route('register.store'), datosDeRegistro(['dni' => '45678912', 'email' => 'maria.quispe@correo.pe']))
        ->assertSessionHasNoErrors();

    expect(Postulante::query()->where('dni', '45678912')->count())->toBe(1)
        ->and(Postulante::query()->whereKeyNot($postulante->id)->where('dni', '45678912')->exists())->toBeTrue();
});

test('el Súper Admin rechaza: audita cuenta.eliminacion_rechazada y la cuenta no cambia', function () {
    $postulante = postulanteConDatos();
    $solicitud = solicitudDeEliminacion($postulante);

    $this->actingAs(superAdminConDobleFactor())
        ->patch("/admin/eliminaciones/{$solicitud->id}", ['estado' => 'rechazada', 'observacion' => 'Tiene un reclamo en trámite.'])
        ->assertSessionHasNoErrors();

    expect($solicitud->fresh())
        ->estado->toBe(EstadoSolicitud::Rechazada)
        ->observacion->toBe('Tiene un reclamo en trámite.')
        ->and(Postulante::query()->findOrFail($postulante->id))
        ->dni->toBe('45678912')
        ->anonimizado_en->toBeNull()
        ->and(cuentaDe($postulante)->email)->toBe('maria.quispe@correo.pe')
        ->and(FormacionAcademica::query()->where('postulante_id', $postulante->id)->count())->toBe(2)
        ->and(auditoriasDeEliminacion('cuenta.eliminacion_rechazada'))->toHaveCount(1)
        ->and(auditoriasDeEliminacion('cuenta.eliminacion_aprobada'))->toHaveCount(0);
});
