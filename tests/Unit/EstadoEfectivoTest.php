<?php

use App\Enums\EstadoConvocatoria;
use App\Services\EstadoEfectivo;
use Carbon\CarbonImmutable;

// Rojo esperado hasta T291: EstadoEfectivo y EstadoConvocatoria aún no existen (R-64).

/**
 * Datos de una convocatoria con el cronograma de postulación y el inicio curricular fijos.
 *
 * @return array{estado: EstadoConvocatoria, postulacion_inicio_en: ?CarbonImmutable, postulacion_cierre_en: ?CarbonImmutable, curricular_inicio_en: ?CarbonImmutable}
 */
function datosDeConvocatoria(EstadoConvocatoria $estado): array
{
    return [
        'estado' => $estado,
        'postulacion_inicio_en' => CarbonImmutable::parse('2026-12-01 13:00:00.000000', 'UTC'),
        'postulacion_cierre_en' => CarbonImmutable::parse('2026-12-11 05:00:00.000000', 'UTC'),
        'curricular_inicio_en' => CarbonImmutable::parse('2026-12-12 13:00:00.000000', 'UTC'),
    ];
}

function instante(string $utc): CarbonImmutable
{
    return CarbonImmutable::parse($utc, 'UTC');
}

test('publicada sigue publicada hasta un microsegundo antes del inicio y pasa a en postulación justo en el inicio', function () {
    $datos = datosDeConvocatoria(EstadoConvocatoria::Publicada);

    expect(EstadoEfectivo::de($datos, instante('2026-12-01 12:59:59.999999')))->toBe(EstadoConvocatoria::Publicada)
        ->and(EstadoEfectivo::de($datos, instante('2026-12-01 13:00:00.000000')))->toBe(EstadoConvocatoria::EnPostulacion);
});

test('en postulación pasa a cerrada justo en el cierre: el intervalo es semiabierto [inicio, cierre)', function () {
    $datos = datosDeConvocatoria(EstadoConvocatoria::EnPostulacion);

    expect(EstadoEfectivo::de($datos, instante('2026-12-11 04:59:59.999999')))->toBe(EstadoConvocatoria::EnPostulacion)
        ->and(EstadoEfectivo::de($datos, instante('2026-12-11 05:00:00.000000')))->toBe(EstadoConvocatoria::Cerrada);
});

test('cerrada pasa a en evaluación en el inicio de la evaluación curricular', function () {
    $datos = datosDeConvocatoria(EstadoConvocatoria::Cerrada);

    expect(EstadoEfectivo::de($datos, instante('2026-12-12 12:59:59.999999')))->toBe(EstadoConvocatoria::Cerrada)
        ->and(EstadoEfectivo::de($datos, instante('2026-12-12 13:00:00.000000')))->toBe(EstadoConvocatoria::EnEvaluacion);
});

test('una publicada con el cierre vencido se muestra cerrada aunque el comando no haya corrido', function () {
    $datos = datosDeConvocatoria(EstadoConvocatoria::Publicada);

    expect(EstadoEfectivo::de($datos, instante('2026-12-11 06:00:00.000000')))->toBe(EstadoConvocatoria::Cerrada);
});

test('una publicada con el inicio curricular vencido se muestra en evaluación, como la dejaría una corrida del comando', function () {
    $datos = datosDeConvocatoria(EstadoConvocatoria::Publicada);

    expect(EstadoEfectivo::de($datos, instante('2026-12-20 00:00:00.000000')))->toBe(EstadoConvocatoria::EnEvaluacion);
});

test('borrador, en evaluación y los estados finales no se adelantan', function (EstadoConvocatoria $estado) {
    $datos = datosDeConvocatoria($estado);

    expect(EstadoEfectivo::de($datos, instante('2027-06-01 00:00:00.000000')))->toBe($estado);
})->with([
    'borrador' => EstadoConvocatoria::Borrador,
    'en evaluación' => EstadoConvocatoria::EnEvaluacion,
    'finalizada' => EstadoConvocatoria::Finalizada,
    'desierta' => EstadoConvocatoria::Desierta,
    'cancelada' => EstadoConvocatoria::Cancelada,
]);

test('sin fechas en el cronograma, el estado guardado no cambia', function () {
    $datos = [
        'estado' => EstadoConvocatoria::Publicada,
        'postulacion_inicio_en' => null,
        'postulacion_cierre_en' => null,
        'curricular_inicio_en' => null,
    ];

    expect(EstadoEfectivo::de($datos, instante('2027-06-01 00:00:00.000000')))->toBe(EstadoConvocatoria::Publicada);
});

test('edicionPermitida() da el permiso de edición según el estado y la hora', function (EstadoConvocatoria $estado, string $ahora, string $esperado) {
    expect(EstadoEfectivo::edicionPermitida(datosDeConvocatoria($estado), instante($ahora)))->toBe($esperado);
})->with([
    'borrador: libre' => [EstadoConvocatoria::Borrador, '2027-06-01 00:00:00.000000', 'libre'],
    'publicada antes del inicio: con fe de erratas' => [EstadoConvocatoria::Publicada, '2026-12-01 12:59:59.999999', 'con_fe_de_erratas'],
    'publicada con el inicio ya pasado: solo posteriores' => [EstadoConvocatoria::Publicada, '2026-12-01 13:00:00.000000', 'solo_posteriores'],
    'en postulación: solo posteriores' => [EstadoConvocatoria::EnPostulacion, '2026-12-05 00:00:00.000000', 'solo_posteriores'],
    'cerrada: solo posteriores' => [EstadoConvocatoria::Cerrada, '2026-12-11 06:00:00.000000', 'solo_posteriores'],
    'en evaluación: solo posteriores' => [EstadoConvocatoria::EnEvaluacion, '2026-12-13 00:00:00.000000', 'solo_posteriores'],
    'finalizada: ninguna' => [EstadoConvocatoria::Finalizada, '2027-06-01 00:00:00.000000', 'ninguna'],
    'desierta: ninguna' => [EstadoConvocatoria::Desierta, '2027-06-01 00:00:00.000000', 'ninguna'],
    'cancelada: ninguna' => [EstadoConvocatoria::Cancelada, '2026-11-01 00:00:00.000000', 'ninguna'],
]);
