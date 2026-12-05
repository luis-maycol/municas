<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoMunicipalidad;
use App\Enums\EstadoPostulacion;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Services\MunicipalidadActual;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T398: ConfirmarPostulacion, EnvioController@store y la ruta
// postulacion.envios.store. La hora se fija respecto de `SELECT CURRENT_TIMESTAMP(6)`, nunca con
// travelTo() (FR-002 a FR-004, SC-002, R-84).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Convocatoria con ese cierre y el borrador completo de un postulante nuevo.
 *
 * @return array{0: Municipalidad, 1: Convocatoria, 2: Postulante, 3: Postulacion}
 */
function borradorConCierre(CarbonImmutable $cierre): array
{
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad, $cierre);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    return [$municipalidad, $convocatoria, $postulante, $postulacion];
}

test('con el cierre dos segundos después de la hora de la BD, el envío se acepta antes del cierre', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConCierre(horaDeLaBd()->addSeconds(2));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'confirmacion']));

    $versiones = versionesDe($postulacion);
    $actual = postulacionDe($postulante, $convocatoria);

    expect($versiones)->toHaveCount(1)
        ->and($versiones[0]->numero)->toBe(1)
        ->and($versiones[0]->enviada_en->lessThan(convocatoriaFresca($convocatoria)->postulacion_cierre_en))->toBeTrue()
        ->and($actual->estado)->toBe(EstadoPostulacion::Enviada)
        ->and($actual->version_vigente_id)->toBe($versiones[0]->id)
        ->and(auditoriasDe('postulacion.enviada'))->toHaveCount(1);
});

test('con el cierre un microsegundo antes de la hora de la BD, el envío se rechaza con el último minuto en hora de Lima', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConCierre(horaDeLaBd()->subMicrosecond());

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)
        ->assertSessionHasErrors(['plazo' => mensajeDeCierre(convocatoriaFresca($convocatoria)->postulacion_cierre_en)]);

    $rechazos = auditoriasDe('postulacion.rechazada_por_plazo');

    expect(versionesDe($postulacion))->toBe([])
        ->and(postulacionDe($postulante, $convocatoria)->estado)->toBe(EstadoPostulacion::Borrador)
        ->and($rechazos)->toHaveCount(1)
        ->and($rechazos[0]->detalle)->toBe(['codigo' => $postulacion->codigo]);
});

test('mover el reloj de PHP no cambia la decisión del plazo', function (int $dias) {
    [, $abierta, $enPlazo, $borradorEnPlazo] = borradorConCierre(horaDeLaBd()->addMinute());
    [, $cerrada, $tarde, $borradorTarde] = borradorConCierre(horaDeLaBd()->subMicrosecond());

    $this->travel($dias)->days();

    enviarPostulacion($enPlazo, $abierta, $borradorEnPlazo->revision)->assertSessionHasNoErrors();
    enviarPostulacion($tarde, $cerrada, $borradorTarde->revision)->assertSessionHasErrors('plazo');

    expect(versionesDe($borradorEnPlazo))->toHaveCount(1)
        ->and(versionesDe($borradorTarde))->toBe([]);
})->with(['un día después' => 1, 'un día antes' => -1]);

test('una prórroga aplicada entre la carga del asistente y el envío hace que el envío se acepte', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConCierre(horaDeLaBd()->subMicrosecond());

    $this->actingAs($postulante->user)->get(rutaDePostulacion('show', $convocatoria))->assertOk();

    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->addHour()]));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    expect(versionesDe($postulacion))->toHaveCount(1);
});

test('una municipalidad suspendida o de baja y una convocatoria cancelada rechazan el envío con su propio mensaje', function (Closure $cambiar, string $mensaje) {
    [$municipalidad, $convocatoria, $postulante, $postulacion] = borradorConCierre(horaDeLaBd()->addDay());

    $cambiar($municipalidad, $convocatoria);

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasErrors(['plazo' => $mensaje]);

    expect(versionesDe($postulacion))->toBe([])
        ->and(auditoriasDe('postulacion.rechazada_por_plazo'))->toBe([]);
})->with([
    'municipalidad suspendida' => [
        fn (Municipalidad $municipalidad) => $municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida, 'suspendida_en' => horaDeLaBd()])->save(),
        'La municipalidad está suspendida y no recibe postulaciones por ahora.',
    ],
    'municipalidad de baja' => [
        fn (Municipalidad $municipalidad) => $municipalidad->forceFill(['estado' => EstadoMunicipalidad::DeBaja, 'dada_de_baja_en' => horaDeLaBd()])->save(),
        'La municipalidad fue dada de baja y ya no recibe postulaciones.',
    ],
    'convocatoria cancelada' => [
        fn (Municipalidad $municipalidad, Convocatoria $convocatoria) => enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update([
            'estado' => EstadoConvocatoria::Cancelada,
            'cancelada_en' => horaDeLaBd(),
        ])),
        'La convocatoria fue cancelada y ya no recibe postulaciones.',
    ],
]);

test('una revisión distinta de la guardada responde 422 en revisión', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConCierre(horaDeLaBd()->addDay());

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision + 1)
        ->assertSessionHasErrors(['revision' => 'Tu postulación cambió en otra ventana; revísala y envíala de nuevo.']);

    expect(versionesDe($postulacion))->toBe([]);
});

test('reintentar ya pasado el cierre la revisión de un envío aceptado devuelve su constancia, sin rechazo', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConCierre(horaDeLaBd()->addHour());

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));

    app(MunicipalidadActual::class)->limpiar();
    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'confirmacion']));

    expect(versionesDe($postulacion))->toHaveCount(1)
        ->and(auditoriasDe('postulacion.rechazada_por_plazo'))->toBe([])
        ->and(auditoriasDe('postulacion.enviada'))->toHaveCount(1);
});
