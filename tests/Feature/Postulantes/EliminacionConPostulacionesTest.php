<?php

use App\Enums\EstadoSolicitud;
use App\Jobs\BorrarArchivos;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\Sustento;
use App\Services\MunicipalidadActual;
use Database\Factories\SustentoFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// T453: qué pasa con las postulaciones al aprobar la eliminación de la cuenta (FR-039, R-98).
// Lo nunca enviado se borra; lo enviado queda intacto, solo para quien lo necesita.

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
    enContextoGlobal(fn () => $postulacion->forceFill([
        'estado' => 'retirada',
        'revision' => $postulacion->revision + 1,
        'retirada_en' => horaDeLaBd(),
    ])->save());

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

test('RRHH sigue viendo el expediente bloqueado después del cierre y la constancia sigue verificándose', function () {
    $postulacion = enviadaConObjetos($this->postulante, $this->enviada);
    $sustento = sustentosGuardados($postulacion)[0];
    $rrhh = rrhhDeConvocatorias($this->municipalidad);

    resolverEliminacion($this->postulante);
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($this->enviada->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));
    app(MunicipalidadActual::class)->limpiar();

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
