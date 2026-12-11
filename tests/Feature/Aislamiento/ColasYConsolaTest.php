<?php

use App\Enums\CargoComite;
use App\Enums\EstadoSustento;
use App\Enums\Rol;
use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Jobs\Concerns\ConTenant;
use App\Jobs\GenerarConstancia;
use App\Jobs\VerificarSustento;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Sustento;
use App\Notifications\ReclamoResuelto;
use App\Services\MunicipalidadActual;
use Database\Factories\SustentoFactory;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Aislamiento\Soporte\NotificacionDePrueba;
use Tests\Feature\Aislamiento\Soporte\TrabajoDePrueba;

beforeEach(function () {
    // Las clases de Soporte usan ConTenant: sin el trait, cargarlas sería un error fatal para toda la suite.
    expect(trait_exists(ConTenant::class))->toBeTrue('Falta el trait App\Jobs\Concerns\ConTenant.');

    TrabajoDePrueba::$correosVistos = null;
});

dataset('trabajos_en_cola', [
    'job' => fn (?int $tenantId, bool $contextoGlobal = false) => Bus::dispatch(new TrabajoDePrueba($tenantId, $contextoGlobal)),
    'notificación' => fn (?int $tenantId, bool $contextoGlobal = false) => Notification::route('mail', 'destino@correo.pe')
        ->notify(new NotificacionDePrueba($tenantId, $contextoGlobal)),
]);

/**
 * Crea una invitación en cada municipalidad (a@… en A y b@… en B) y devuelve ambas municipalidades.
 *
 * @return array{0: Municipalidad, 1: Municipalidad}
 */
function municipalidadesConInvitaciones(): array
{
    $municipalidadA = Municipalidad::factory()->create();
    $municipalidadB = Municipalidad::factory()->create();

    app(MunicipalidadActual::class)->sinAislamiento(function () use ($municipalidadA, $municipalidadB): void {
        Invitacion::factory()->create(['tenant_id' => $municipalidadA->id, 'email' => 'a@correo.pe', 'nombre' => 'Original']);
        Invitacion::factory()->create(['tenant_id' => $municipalidadB->id, 'email' => 'b@correo.pe', 'nombre' => 'Original']);
    });

    return [$municipalidadA, $municipalidadB];
}

/**
 * @return array<string, string>
 */
function nombresDeInvitaciones(): array
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): array => Invitacion::query()->orderBy('email')->pluck('nombre', 'email')->all(),
    );
}

it('falla con ContextoDeTenantNoDefinidoException y no toca filas si tenantId es nulo sin declarar contextoGlobal', function (Closure $encolar) {
    municipalidadesConInvitaciones();

    expect(fn () => $encolar(null))->toThrow(ContextoDeTenantNoDefinidoException::class)
        ->and(TrabajoDePrueba::$correosVistos)->toBeNull()
        ->and(nombresDeInvitaciones())->toBe(['a@correo.pe' => 'Original', 'b@correo.pe' => 'Original']);
})->with('trabajos_en_cola');

it('con tenantId establece esa municipalidad, solo ve y modifica sus filas y al terminar vuelve a fallar cerrado', function (Closure $encolar) {
    [$municipalidadA] = municipalidadesConInvitaciones();

    $encolar($municipalidadA->id);

    expect(TrabajoDePrueba::$correosVistos)->toBe(['a@correo.pe'])
        ->and(nombresDeInvitaciones())->toBe(['a@correo.pe' => TrabajoDePrueba::MARCA, 'b@correo.pe' => 'Original'])
        ->and(app(MunicipalidadActual::class)->id())->toBeNull()
        ->and(fn () => Invitacion::query()->count())->toThrow(ContextoDeTenantNoDefinidoException::class);
})->with('trabajos_en_cola');

it('con tenantId nulo y contextoGlobal declarado se ejecuta sin excepción en contexto global', function (Closure $encolar) {
    municipalidadesConInvitaciones();

    $encolar(null, true);

    expect(TrabajoDePrueba::$correosVistos)->toBe(['a@correo.pe', 'b@correo.pe'])
        ->and(app(MunicipalidadActual::class)->enContextoGlobal())->toBeFalse()
        ->and(fn () => Invitacion::query()->count())->toThrow(ContextoDeTenantNoDefinidoException::class);
})->with('trabajos_en_cola');

it('un comando de consola que no declara sinAislamiento() falla con la misma excepción', function () {
    municipalidadesConInvitaciones();

    Artisan::command('municas:prueba-sin-contexto', fn () => Invitacion::query()->count());

    expect(fn () => Artisan::call('municas:prueba-sin-contexto'))->toThrow(ContextoDeTenantNoDefinidoException::class);
});

// FR-034, SC-005 (T439): los dos trabajos de la postulación fallan cerrados sin `tenantId`. El
// constructor lo exige; aquí se vacía como llegaría un trabajo mal serializado.
it('VerificarSustento sin tenantId falla cerrado y no toca el sustento', function () {
    Storage::fake('archivos');
    $municipalidad = Municipalidad::factory()->create();
    $postulacion = borradorCompletoDe(crearPostulante(), puestoDe(convocatoriaAbierta($municipalidad)));
    $sustento = enContextoGlobal(fn (): Sustento => Sustento::factory()->de($postulacion)
        ->paraRequisito($postulacion->puesto->requisitos()->firstOrFail())->subido()->create());
    Storage::disk('archivos')->put($sustento->clave, SustentoFactory::CONTENIDO);
    $leer = fn (): array => consultarSinAislamiento(fn (): array => Sustento::query()->findOrFail($sustento->id)->only(['estado', 'clave']));
    $trabajo = new VerificarSustento($municipalidad->id, $sustento->id);
    $trabajo->tenantId = null;

    expect(fn () => Bus::dispatch($trabajo))->toThrow(ContextoDeTenantNoDefinidoException::class)
        ->and($leer())->toBe(['estado' => EstadoSustento::Subido, 'clave' => $sustento->clave])
        ->and(Storage::disk('archivos')->exists($sustento->clave))->toBeTrue();

    // Control: con su municipalidad, el mismo trabajo sí lo procesa.
    Bus::dispatch(new VerificarSustento($municipalidad->id, $sustento->id));

    expect($leer()['estado'])->toBe(EstadoSustento::Verificado);
});

it('GenerarConstancia sin tenantId falla cerrado y no genera nada', function () {
    Storage::fake('archivos');
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();
    $puesto = puestoDe($convocatoria);
    $postulacion = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->de($puesto)->enviada()->create(['postulante_id' => $postulante->id]));
    $version = versionesDe($postulacion)[0];
    $clave = fn (): ?string => versionesDe($postulacion)[0]->constancia_clave;
    $trabajo = new GenerarConstancia($municipalidad->id, $version->id);
    $trabajo->tenantId = null;

    expect(fn () => Bus::dispatch($trabajo))->toThrow(ContextoDeTenantNoDefinidoException::class)
        ->and($clave())->toBeNull()
        ->and(Storage::disk('archivos')->allFiles())->toBe([]);

    Bus::dispatch(new GenerarConstancia($municipalidad->id, $version->id));

    expect($clave())->not->toBeNull();
});

test('presentar y resolver un reclamo no encolan trabajo de la 006: la petición hace todo; resolver solo encola el aviso al postulante (R-108; feature 007, FR-004)', function () {
    Storage::fake('archivos');
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad);
    $rrhh = miembroDelPanel($convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $vocal = miembroDelPanel($convocatoria);
    [$acta, , $noApto] = dosEvaluadasConActa($convocatoria, $rrhh);
    $publicacion = publicarCurricular($convocatoria, $rrhh, $acta);
    abrirElPlazoDeReclamos($publicacion);

    Bus::fake();
    presentarReclamoComo($noApto, $convocatoria, $publicacion)->assertSessionHasNoErrors();

    Bus::assertNothingDispatched();

    resolverReclamoComo($vocal, $convocatoria, reclamoDe($publicacion, $noApto))->assertSessionHasNoErrors();

    // Lo único en cola es el correo «Reclamo resuelto» de la 007; la resolución ya quedó hecha en la petición.
    Bus::assertDispatchedTimes(SendQueuedNotifications::class, 1);
    Bus::assertDispatched(SendQueuedNotifications::class, fn (SendQueuedNotifications $trabajo): bool => $trabajo->notification instanceof ReclamoResuelto);
});
