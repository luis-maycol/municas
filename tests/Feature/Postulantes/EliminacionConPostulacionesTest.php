<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoSolicitud;
use App\Jobs\BorrarArchivos;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\Sustento;
use App\Notifications\EliminacionCuentaResuelta;
use App\Services\MunicipalidadActual;
use Database\Factories\SustentoFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

// T453: qué pasa con las postulaciones al aprobar la eliminación de la cuenta (FR-039, R-98).
// Lo nunca enviado se borra; lo enviado queda intacto, solo para quien lo necesita.
// T459: mientras haya una postulación enviada en una convocatoria abierta, ni se solicita ni se
// aprueba (R-98). Las retiradas no bloquean.

beforeEach(function () {
    Notification::fake();
    Storage::fake('archivos');
    Storage::disk('archivos')->buildTemporaryUrlsUsing(
        fn (string $ruta, DateTimeInterface $vence, array $opciones): string => 'https://r2.test/'.$ruta,
    );

    $this->municipalidad = Municipalidad::factory()->create();
    $this->enviada = convocatoriaAbierta($this->municipalidad);
    $this->enBorrador = convocatoriaAbierta($this->municipalidad);
    $this->postulante = crearPostulante(datos: ['dni' => '45678912', 'nombres' => 'Ana Quispe Huamán']);
});

const MOTIVO_PARA_EL_POSTULANTE = 'Tienes postulaciones enviadas en convocatorias abiertas. Retíralas o espera a que cierren para eliminar tu cuenta.';

const MOTIVO_PARA_EL_SUPER_ADMIN = 'No se puede aprobar: tiene postulaciones enviadas en convocatorias abiertas. Podrá aprobarse cuando las retire o cuando cierren.';

/**
 * Vence el plazo con la hora de la BD.
 */
function vencerPlazoAntesDeEliminar(Convocatoria $convocatoria): void
{
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));
    app(MunicipalidadActual::class)->limpiar();
}

function retirarSinPasarPorLaRuta(Postulacion $postulacion): void
{
    enContextoGlobal(fn () => $postulacion->forceFill([
        'estado' => 'retirada',
        'revision' => $postulacion->revision + 1,
        'retirada_en' => horaDeLaBd(),
    ])->save());
}

function pedirEliminacion(Postulante $postulante): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->post(route('postulante.perfil.eliminacion.store'), ['motivo' => 'Ya no la usaré.']);
}

/**
 * Borrador completo con los objetos de sus sustentos en el disco.
 */
function borradorConObjetos(Postulante $postulante, Convocatoria $convocatoria): Postulacion
{
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    foreach (sustentosGuardados($postulacion) as $sustento) {
        Storage::disk('archivos')->put($sustento->clave, SustentoFactory::CONTENIDO);
    }

    return $postulacion;
}

function enviadaConObjetos(Postulante $postulante, Convocatoria $convocatoria): Postulacion
{
    $borrador = borradorConObjetos($postulante, $convocatoria);
    enviarPostulacion($postulante, $convocatoria, $borrador->revision)->assertSessionHasNoErrors();

    return postulacionDe($postulante, $convocatoria);
}

/**
 * @return list<Sustento>
 */
function sustentosGuardados(Postulacion $postulacion): array
{
    return consultarSinAislamiento(fn (): array => Sustento::query()->where('postulacion_id', $postulacion->id)->orderBy('id')->get()->all());
}

/**
 * Un sustento agregado al borrador después del envío, que ninguna versión usa.
 */
function sustentoSinEnviar(Postulacion $postulacion): Sustento
{
    return enContextoGlobal(function () use ($postulacion): Sustento {
        $sustento = Sustento::factory()->de($postulacion)->verificado()->create();
        Storage::disk('archivos')->put($sustento->clave, SustentoFactory::CONTENIDO);

        return $sustento;
    });
}

function resolverEliminacion(Postulante $postulante, string $estado = 'aprobada'): void
{
    $solicitud = SolicitudEliminacionCuenta::factory()->for($postulante)->create(['estado' => EstadoSolicitud::Pendiente]);
    app(MunicipalidadActual::class)->limpiar();

    test()->actingAs(superAdminConDobleFactor())
        ->patch("/admin/eliminaciones/{$solicitud->id}", ['estado' => $estado, 'observacion' => 'Revisado.'])
        ->assertSessionHasNoErrors();

    auth()->logout();
    app(MunicipalidadActual::class)->limpiar();
}

test('al aprobar se borran los borradores nunca enviados, con sus sustentos y sus archivos', function () {
    $borrador = borradorConObjetos($this->postulante, $this->enBorrador);
    $claves = array_column(sustentosGuardados($borrador), 'clave');

    resolverEliminacion($this->postulante);

    expect($claves)->not->toBeEmpty()
        ->and(postulacionDe($this->postulante, $this->enBorrador))->toBeNull()
        ->and(sustentosGuardados($borrador))->toBeEmpty();
    Storage::disk('archivos')->assertMissing($claves);
});

test('al aprobar la postulación enviada queda intacta y solo se borra lo que no se envió', function () {
    $postulacion = enviadaConObjetos($this->postulante, $this->enviada);
    $enviados = array_column(sustentosGuardados($postulacion), 'clave');
    $contenido = versionesDe($postulacion)[0]->contenido;
    $sinEnviar = sustentoSinEnviar($postulacion);
    vencerPlazoAntesDeEliminar($this->enviada);

    resolverEliminacion($this->postulante);

    $despues = postulacionDe($this->postulante, $this->enviada);

    expect($despues->estado->value)->toBe('enviada')
        ->and($despues->borrador)->toEqual(['respuestas' => [], 'bonificaciones' => [], 'declaraciones' => []])
        ->and(versionesDe($despues)[0]->contenido)->toEqual($contenido)
        ->and(array_column(sustentosGuardados($despues), 'clave'))->toEqual($enviados);
    Storage::disk('archivos')->assertExists($enviados);
    Storage::disk('archivos')->assertMissing($sinEnviar->clave);
});

test('una postulación retirada tiene versiones y se conserva como enviada', function () {
    $postulacion = enviadaConObjetos($this->postulante, $this->enviada);
    retirarSinPasarPorLaRuta($postulacion);

    resolverEliminacion($this->postulante);

    expect(versionesDe($postulacion))->toHaveCount(1);
    Storage::disk('archivos')->assertExists(array_column(sustentosGuardados($postulacion), 'clave'));
});

test('los borradores de otro postulante no se tocan', function () {
    $otro = crearPostulante();
    $ajeno = borradorConObjetos($otro, $this->enBorrador);
    borradorConObjetos($this->postulante, $this->enBorrador);

    resolverEliminacion($this->postulante);

    expect(postulacionDe($otro, $this->enBorrador))->not->toBeNull();
    Storage::disk('archivos')->assertExists(array_column(sustentosGuardados($ajeno), 'clave'));
});

test('al rechazar no se borra nada', function () {
    $borrador = borradorConObjetos($this->postulante, $this->enBorrador);

    resolverEliminacion($this->postulante, 'rechazada');

    expect(postulacionDe($this->postulante, $this->enBorrador))->not->toBeNull();
    Storage::disk('archivos')->assertExists(array_column(sustentosGuardados($borrador), 'clave'));
});

test('los archivos se borran en cola con el tenant explícito', function () {
    $borrador = borradorConObjetos($this->postulante, $this->enBorrador);
    $claves = array_column(sustentosGuardados($borrador), 'clave');
    Queue::fake([BorrarArchivos::class]);

    resolverEliminacion($this->postulante);

    Queue::assertPushed(BorrarArchivos::class, fn (BorrarArchivos $trabajo): bool => $trabajo->tenantId === $this->municipalidad->id
        && $trabajo->claves === $claves);
});

test('RRHH sigue viendo el expediente bloqueado y la constancia sigue verificándose', function () {
    $postulacion = enviadaConObjetos($this->postulante, $this->enviada);
    $sustento = sustentosGuardados($postulacion)[0];
    $rrhh = rrhhDeConvocatorias($this->municipalidad);

    vencerPlazoAntesDeEliminar($this->enviada);
    resolverEliminacion($this->postulante);

    $slug = $this->municipalidad->slug;

    $this->actingAs($rrhh)
        ->get(route('seleccion.postulaciones.show', [$slug, $this->enviada->id, $postulacion->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('expediente.identidad.dni', '45678912')
            ->where('expediente.identidad.nombres', 'Ana Quispe Huamán'));
    $this->actingAs($rrhh)
        ->get(route('seleccion.sustentos.show', [$slug, $this->enviada->id, $postulacion->id, $sustento->id]))
        ->assertRedirect('https://r2.test/'.$sustento->clave);

    auth()->logout();
    app(MunicipalidadActual::class)->limpiar();

    $this->get(route('portal.constancias.show', [$slug, $postulacion->codigo]))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('integridad', true)
            ->where('versiones.0.estado', 'vigente'));
});

test('con una postulación enviada en una convocatoria abierta no se puede solicitar', function () {
    enviadaConObjetos($this->postulante, $this->enviada);

    pedirEliminacion($this->postulante)->assertSessionHasErrors(['motivo' => MOTIVO_PARA_EL_POSTULANTE]);

    expect(SolicitudEliminacionCuenta::query()->where('postulante_id', $this->postulante->id)->exists())->toBeFalse();
});

test('se puede solicitar si la enviada ya no está en una convocatoria abierta', function (string $caso) {
    $postulacion = enviadaConObjetos($this->postulante, $this->enviada);

    match ($caso) {
        'retirada' => retirarSinPasarPorLaRuta($postulacion),
        'cerrada' => vencerPlazoAntesDeEliminar($this->enviada),
        'cancelada' => enContextoGlobal(fn () => Convocatoria::query()->whereKey($this->enviada->id)->update(['estado' => EstadoConvocatoria::Cancelada, 'cancelada_en' => horaDeLaBd()])),
    };

    pedirEliminacion($this->postulante)->assertSessionHasNoErrors();

    expect(SolicitudEliminacionCuenta::query()->where('postulante_id', $this->postulante->id)->count())->toBe(1);
})->with(['retirada', 'cerrada', 'cancelada']);

test('un borrador en una convocatoria abierta no bloquea la solicitud', function () {
    borradorConObjetos($this->postulante, $this->enBorrador);

    pedirEliminacion($this->postulante)->assertSessionHasNoErrors();
});

test('el Súper Admin no puede aprobarla mientras siga abierta y ve el motivo', function () {
    enviadaConObjetos($this->postulante, $this->enviada);
    $borrador = borradorConObjetos($this->postulante, $this->enBorrador);
    $solicitud = SolicitudEliminacionCuenta::factory()->for($this->postulante)->create(['estado' => EstadoSolicitud::Pendiente]);
    app(MunicipalidadActual::class)->limpiar();
    $superAdmin = superAdminConDobleFactor();

    $this->actingAs($superAdmin)->get(route('admin.eliminaciones.index'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('solicitudes.data.0.bloqueo', MOTIVO_PARA_EL_SUPER_ADMIN));

    $this->patch(route('admin.eliminaciones.update', $solicitud), ['estado' => 'aprobada'])
        ->assertSessionHasErrors(['estado' => MOTIVO_PARA_EL_SUPER_ADMIN]);

    expect($solicitud->fresh()->estado)->toBe(EstadoSolicitud::Pendiente)
        ->and(Postulante::query()->findOrFail($this->postulante->id)->dni)->toBe('45678912')
        ->and(postulacionDe($this->postulante, $this->enBorrador))->not->toBeNull();
    Storage::disk('archivos')->assertExists(array_column(sustentosGuardados($borrador), 'clave'));
    // Enviar la postulación sí manda «Postulación recibida» (feature 007); lo que no sale es la resolución.
    Notification::assertNotSentTo($this->postulante->user, EliminacionCuentaResuelta::class);
    Notification::assertSentOnDemandTimes(EliminacionCuentaResuelta::class, 0);
});

test('mientras esté bloqueada, el Súper Admin sí puede rechazarla', function () {
    enviadaConObjetos($this->postulante, $this->enviada);

    resolverEliminacion($this->postulante, 'rechazada');

    expect(SolicitudEliminacionCuenta::query()->where('postulante_id', $this->postulante->id)->sole()->estado)->toBe(EstadoSolicitud::Rechazada);
});

test('el perfil y la revisión saben si la eliminación está bloqueada', function () {
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($this->postulante->user)->get(route('postulante.perfil.show'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('eliminacionBloqueada', null));

    auth()->logout();
    enviadaConObjetos($this->postulante, $this->enviada);
    app(MunicipalidadActual::class)->limpiar();

    $this->actingAs($this->postulante->user)->get(route('postulante.perfil.show'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('eliminacionBloqueada', MOTIVO_PARA_EL_POSTULANTE));
});
