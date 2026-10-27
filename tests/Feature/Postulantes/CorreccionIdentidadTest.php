<?php

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Enums\EstadoSolicitud;
use App\Models\Auditoria;
use App\Models\Municipalidad;
use App\Models\Postulante;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\User;
use App\Notifications\CorreccionIdentidadResuelta;
use App\Notifications\ValidacionCorreccionIdentidad;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * @return Collection<int, Auditoria>
 */
function auditoriasDeCorreccion(string $accion): Collection
{
    return consultarSinAislamiento(fn (): Collection => Auditoria::query()->where('accion', $accion)->get());
}

/**
 * Doble del reloj de la BD fijado en un instante conocido: el cálculo de días hábiles parte
 * de `RelojDeBaseDeDatos::ahora()` y no de la hora de PHP.
 */
function fijarRelojDeLaBd(string $instanteUtc): void
{
    test()->partialMock(RelojDeBaseDeDatos::class)
        ->shouldReceive('ahora')
        ->andReturn(CarbonImmutable::parse($instanteUtc, 'UTC'));
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeCorreccion(array $cambios = []): array
{
    return [
        'campo' => 'nombres',
        'valor_solicitado' => 'María Quispe Huamani',
        'motivo' => 'Mi segundo apellido está mal escrito.',
        ...$cambios,
    ];
}

function solicitudDeCorreccion(Postulante $postulante, string $campo, string $valorActual, string $valorSolicitado): SolicitudCorreccionIdentidad
{
    return SolicitudCorreccionIdentidad::factory()->for($postulante)->create([
        'campo' => $campo,
        'valor_actual' => $valorActual,
        'valor_solicitado' => $valorSolicitado,
        'estado' => EstadoSolicitud::Pendiente,
    ]);
}

beforeEach(function () {
    Notification::fake();
});

test('la solicitud exige campo, valor solicitado y motivo', function (string $faltante) {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)->postJson('/postulante/perfil/correcciones', datosDeCorreccion([$faltante => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($faltante);

    expect(SolicitudCorreccionIdentidad::query()->count())->toBe(0);
})->with(['campo', 'valor_solicitado', 'motivo']);

test('la solicitud queda pendiente con el valor actual y vence a 5 días hábiles', function (string $solicitadaEn, string $venceEn) {
    $postulante = crearPostulante(datos: ['nombres' => 'María Quispe Huamán']);
    fijarRelojDeLaBd($solicitadaEn);

    $this->actingAs($postulante->user)->post('/postulante/perfil/correcciones', datosDeCorreccion())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $solicitud = SolicitudCorreccionIdentidad::query()->where('postulante_id', $postulante->id)->sole();

    expect($solicitud->estado)->toBe(EstadoSolicitud::Pendiente)
        ->and($solicitud->valor_actual)->toBe('María Quispe Huamán')
        ->and($solicitud->valor_solicitado)->toBe('María Quispe Huamani')
        ->and($solicitud->revision_vence_en->toDateTimeString())->toBe($venceEn);
})->with([
    // Lunes a viernes, sin feriados: el viernes vence el viernes siguiente.
    'viernes' => ['2026-10-23 15:00:00', '2026-10-30 15:00:00'],
    'miércoles' => ['2026-10-21 15:00:00', '2026-10-28 15:00:00'],
    // Sábado 02:00 UTC es viernes 21:00 en Lima: cuenta desde el viernes de Lima y vence el
    // viernes siguiente a las 21:00 de Lima, guardado en UTC (contado en UTC sería el 30).
    'viernes de noche en Lima' => ['2026-10-24 02:00:00', '2026-10-31 02:00:00'],
]);

test('con una postulación enviada en una convocatoria abierta la solicitud se rechaza', function () {
    app()->bind(PostulacionesAbiertasDelPostulante::class, fn (): PostulacionesAbiertasDelPostulante => new class implements PostulacionesAbiertasDelPostulante
    {
        public function existe(Postulante $postulante): bool
        {
            return true;
        }
    });
    $postulante = crearPostulante();

    $respuesta = $this->actingAs($postulante->user)->postJson('/postulante/perfil/correcciones', datosDeCorreccion())
        ->assertUnprocessable();

    expect(json_encode($respuesta->json('errors'), JSON_UNESCAPED_UNICODE))->toContain('postulación')
        ->and(SolicitudCorreccionIdentidad::query()->count())->toBe(0);
});

test('con una postulación abierta al resolver, la aprobación se rechaza y la solicitud sigue pendiente', function () {
    $postulante = crearPostulante(datos: ['nombres' => 'María Quispe Huamán']);
    $solicitud = solicitudDeCorreccion($postulante, 'nombres', 'María Quispe Huamán', 'María Quispe Huamani');
    app()->bind(PostulacionesAbiertasDelPostulante::class, fn (): PostulacionesAbiertasDelPostulante => new class implements PostulacionesAbiertasDelPostulante
    {
        public function existe(Postulante $postulante): bool
        {
            return true;
        }
    });

    $respuesta = $this->actingAs(superAdminConDobleFactor())
        ->patchJson("/admin/correcciones/{$solicitud->id}", ['estado' => 'aprobada'])
        ->assertUnprocessable();

    expect(json_encode($respuesta->json('errors'), JSON_UNESCAPED_UNICODE))->toContain('postulación')
        ->and($postulante->fresh()->nombres)->toBe('María Quispe Huamán')
        ->and($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Pendiente)
        ->and(auditoriasDeCorreccion('identidad.corregida'))->toHaveCount(0);
    Notification::assertNothingSent();
});

test('el Súper Admin aprueba: aplica el valor, audita identidad.corregida sin valores y notifica', function () {
    $postulante = crearPostulante(datos: ['nombres' => 'María Quispe Huamán']);
    $solicitud = solicitudDeCorreccion($postulante, 'nombres', 'María Quispe Huamán', 'María Quispe Huamani');
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)->patch("/admin/correcciones/{$solicitud->id}", ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $solicitud->refresh();
    $auditoria = auditoriasDeCorreccion('identidad.corregida')->sole();

    expect($postulante->fresh()->nombres)->toBe('María Quispe Huamani')
        ->and($solicitud->estado)->toBe(EstadoSolicitud::Aprobada)
        ->and($solicitud->revisada_por)->toBe($superAdmin->id)
        ->and($solicitud->revisada_en)->not->toBeNull()
        ->and($solicitud->notificada_en)->not->toBeNull()
        ->and($auditoria->actor_id)->toBe($superAdmin->id)
        ->and($auditoria->tenant_id)->toBeNull()
        ->and($auditoria->detalle)->toEqual(['campo' => 'nombres', 'solicitud_id' => $solicitud->id, 'resultado' => 'aprobada']);
    Notification::assertSentTo($postulante->user, CorreccionIdentidadResuelta::class);
});

test('al aprobar una corrección de DNI o de fecha de nacimiento la auditoría no guarda el valor ni enmascarado', function (string $campo, string $actual, string $solicitado) {
    $postulante = crearPostulante(datos: [$campo => $actual]);
    $solicitud = solicitudDeCorreccion($postulante, $campo, $actual, $solicitado);

    $this->actingAs(superAdminConDobleFactor())->patch("/admin/correcciones/{$solicitud->id}", ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();

    $auditoria = auditoriasDeCorreccion('identidad.corregida')->sole();
    $detalle = (string) json_encode($auditoria->detalle, JSON_UNESCAPED_UNICODE);

    expect($auditoria->detalle)->toEqual(['campo' => $campo, 'solicitud_id' => $solicitud->id, 'resultado' => 'aprobada'])
        ->and($detalle)->not->toContain(substr($actual, -4))->not->toContain(substr($solicitado, -4));
})->with([
    'DNI' => ['dni', '45678912', '45678921'],
    'fecha de nacimiento' => ['fecha_nacimiento', '1990-05-10', '1991-06-11'],
]);

test('tras corregir los nombres y anonimizar la cuenta, ninguna auditoría contiene los nombres antiguos ni los nuevos', function () {
    $postulante = crearPostulante(datos: ['nombres' => 'María Quispe Huamán']);
    $solicitud = solicitudDeCorreccion($postulante, 'nombres', 'María Quispe Huamán', 'María Quispe Huamani');
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)->patch("/admin/correcciones/{$solicitud->id}", ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();

    $eliminacion = SolicitudEliminacionCuenta::factory()->for($postulante)->create(['estado' => EstadoSolicitud::Pendiente]);
    $this->actingAs($superAdmin)->patch("/admin/eliminaciones/{$eliminacion->id}", ['estado' => 'aprobada'])
        ->assertSessionHasNoErrors();

    $filas = consultarSinAislamiento(fn () => Auditoria::query()->get())
        ->map(fn (Auditoria $fila): string => (string) json_encode($fila->getAttributes(), JSON_UNESCAPED_UNICODE))
        ->implode("\n");

    expect($postulante->fresh()->nombres)->toBeNull()
        ->and($filas)->toContain('identidad.corregida')->toContain('cuenta.eliminacion_aprobada')
        ->and($filas)->not->toContain('María Quispe Huamán')->not->toContain('María Quispe Huamani')->not->toContain('Huaman');
});

test('el Súper Admin rechaza con observación: el dato no cambia, se notifica y se fija notificada_en', function () {
    $postulante = crearPostulante(datos: ['nombres' => 'María Quispe Huamán']);
    $solicitud = solicitudDeCorreccion($postulante, 'nombres', 'María Quispe Huamán', 'Otra Persona');

    $this->actingAs(superAdminConDobleFactor())->patch("/admin/correcciones/{$solicitud->id}", [
        'estado' => 'rechazada',
        'observacion' => 'El dato no coincide con RENIEC.',
    ])->assertSessionHasNoErrors();

    $solicitud->refresh();

    expect($postulante->fresh()->nombres)->toBe('María Quispe Huamán')
        ->and($solicitud->estado)->toBe(EstadoSolicitud::Rechazada)
        ->and($solicitud->observacion)->toBe('El dato no coincide con RENIEC.')
        ->and($solicitud->notificada_en)->not->toBeNull()
        ->and(auditoriasDeCorreccion('identidad.corregida'))->toHaveCount(0);
    Notification::assertSentTo($postulante->user, CorreccionIdentidadResuelta::class);
});

test('pedir la validación envía ValidacionCorreccionIdentidad al correo del postulante y audita identidad.validacion_enviada', function () {
    $postulante = crearPostulante();
    $solicitud = solicitudDeCorreccion($postulante, 'nombres', 'María Quispe Huamán', 'María Quispe Huamani');
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)->post("/admin/correcciones/{$solicitud->id}/validacion", [
        'consulta' => '¿Confirma que su segundo apellido es Huamani?',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $auditoria = auditoriasDeCorreccion('identidad.validacion_enviada')->sole();

    expect($auditoria->actor_id)->toBe($superAdmin->id)
        ->and($auditoria->tenant_id)->toBeNull()
        ->and($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Pendiente);
    Notification::assertSentTo($postulante->user, ValidacionCorreccionIdentidad::class);
});

test('RRHH no puede revisar correcciones de identidad: 403', function () {
    $postulante = crearPostulante();
    $solicitud = solicitudDeCorreccion($postulante, 'nombres', 'María Quispe Huamán', 'Otra Persona');
    $rrhh = crearUsuarioGlobal(User::factory()->rrhh(Municipalidad::factory()->create())->conDobleFactor());

    $this->actingAs($rrhh)->get('/admin/correcciones')->assertForbidden();
    $this->actingAs($rrhh)->patch("/admin/correcciones/{$solicitud->id}", ['estado' => 'aprobada'])->assertForbidden();
    $this->actingAs($rrhh)->post("/admin/correcciones/{$solicitud->id}/validacion", ['consulta' => 'x'])->assertForbidden();

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Pendiente);
    Notification::assertNothingSent();
});
