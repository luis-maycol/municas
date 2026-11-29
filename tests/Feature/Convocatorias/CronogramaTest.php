<?php

use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

// Rojo esperado hasta T311: GuardarCronogramaRequest, GuardarCronograma y la ruta
// rrhh.cronograma.update (US2-2 y US2-3; FR-007, FR-008, FR-010, R-63).

/**
 * Cronograma fijo de diciembre de 2026 en hora de Lima (no se publica: el pasado no importa).
 *
 * @param  array<string, string|null>  $cambios
 * @return array<string, string|null>
 */
function cronogramaDeDiciembre(array $cambios = []): array
{
    return [
        'difusion_inicio_en' => '2026-11-16T08:00',
        'difusion_fin_en' => '2026-11-30T23:59',
        'postulacion_inicio_en' => '2026-12-01T08:00',
        'postulacion_cierre_en' => '2026-12-10T23:59',
        'curricular_inicio_en' => '2026-12-11T08:00',
        'curricular_fin_en' => '2026-12-14T23:59',
        'resultados_curriculares_en' => '2026-12-15T18:00',
        'reclamos_inicio_en' => '2026-12-16T08:00',
        'reclamos_fin_en' => '2026-12-16T23:59',
        'absolucion_inicio_en' => '2026-12-17T08:00',
        'absolucion_fin_en' => '2026-12-17T23:59',
        'entrevista_inicio_en' => '2026-12-18T08:00',
        'entrevista_fin_en' => '2026-12-18T17:59',
        'resultados_finales_en' => '2026-12-19T12:00',
        ...$cambios,
    ];
}

function guardarCronograma(Municipalidad $municipalidad, Convocatoria $convocatoria, array $fechas, int $version = 1): TestResponse
{
    return test()->actingAs(rrhhDeConvocatorias($municipalidad))
        ->from(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]))
        ->put(route('rrhh.cronograma.update', [$municipalidad, $convocatoria]), [...$fechas, 'version' => $version]);
}

test('un inicio en hora de Lima se guarda en UTC y vuelve igual al formulario', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    guardarCronograma($municipalidad, $convocatoria, cronogramaDeDiciembre())->assertSessionHasNoErrors();

    $guardada = convocatoriaFresca($convocatoria);

    expect($guardada->postulacion_inicio_en->format('Y-m-d H:i:s.u'))->toBe('2026-12-01 13:00:00.000000')
        ->and($guardada->resultados_curriculares_en->format('Y-m-d H:i:s'))->toBe('2026-12-15 23:00:00')
        ->and($guardada->version)->toBe(2);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->get(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('cronograma.postulacion_inicio_en', '2026-12-01T08:00'));
});

test('un fin de plazo 23:59 se guarda como las 00:00 del día siguiente y el formulario vuelve a mostrar 23:59', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $fechas = cronogramaDeDiciembre();

    guardarCronograma($municipalidad, $convocatoria, $fechas)->assertSessionHasNoErrors();

    $guardada = convocatoriaFresca($convocatoria);

    // Los seis fines guardan el minuto siguiente (R-63); los inicios y resultados, tal cual.
    expect($guardada->postulacion_cierre_en->format('Y-m-d H:i:s'))->toBe('2026-12-11 05:00:00')
        ->and($guardada->difusion_fin_en->format('Y-m-d H:i:s'))->toBe('2026-12-01 05:00:00')
        ->and($guardada->curricular_fin_en->format('Y-m-d H:i:s'))->toBe('2026-12-15 05:00:00')
        ->and($guardada->reclamos_fin_en->format('Y-m-d H:i:s'))->toBe('2026-12-17 05:00:00')
        ->and($guardada->absolucion_fin_en->format('Y-m-d H:i:s'))->toBe('2026-12-18 05:00:00')
        ->and($guardada->entrevista_fin_en->format('Y-m-d H:i:s'))->toBe('2026-12-18 23:00:00')
        ->and($guardada->resultados_finales_en->format('Y-m-d H:i:s'))->toBe('2026-12-19 17:00:00')
        ->and($guardada->difusion_inicio_en->format('Y-m-d H:i:s'))->toBe('2026-11-16 13:00:00');

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->get(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('cronograma', $fechas));
});

test('un inicio igual al fin guardado de la etapa anterior cumple el orden', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    // Fin de la difusión 23:59 del 30 (se guarda 00:00 del 1) e inicio de la postulación 00:00 del 1.
    guardarCronograma($municipalidad, $convocatoria, cronogramaDeDiciembre(['postulacion_inicio_en' => '2026-12-01T00:00']))
        ->assertSessionHasNoErrors();

    $guardada = convocatoriaFresca($convocatoria);

    expect($guardada->postulacion_inicio_en->equalTo($guardada->difusion_fin_en))->toBeTrue();
});

test('el borrador acepta un cronograma incompleto', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $incompleto = array_map(fn (): ?string => null, cronogramaDeDiciembre());
    $incompleto['postulacion_inicio_en'] = '2026-12-01T08:00';
    $incompleto['postulacion_cierre_en'] = '2026-12-10T23:59';

    guardarCronograma($municipalidad, $convocatoria, $incompleto)->assertSessionHasNoErrors();

    $guardada = convocatoriaFresca($convocatoria);

    expect($guardada->postulacion_cierre_en->format('Y-m-d H:i'))->toBe('2026-12-11 05:00')
        ->and($guardada->difusion_inicio_en)->toBeNull()
        ->and($guardada->resultados_finales_en)->toBeNull();
});

test('cada etapa invertida o pisada da un error en su etapa con el motivo', function (array $cambios, string $campo, string $mensaje) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    guardarCronograma($municipalidad, $convocatoria, cronogramaDeDiciembre($cambios))
        ->assertSessionHasErrors([$campo => $mensaje]);

    expect(convocatoriaFresca($convocatoria)->postulacion_inicio_en)->toBeNull()
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(1);
})->with([
    'postulación invertida' => [
        ['postulacion_cierre_en' => '2026-11-30T23:59', 'postulacion_inicio_en' => '2026-12-05T08:00'],
        'postulacion_cierre_en',
        'La postulación debe terminar después de empezar.',
    ],
    'difusión invertida' => [
        ['difusion_fin_en' => '2026-11-10T23:59'],
        'difusion_fin_en',
        'La difusión en Talento Perú debe terminar después de empezar.',
    ],
    'postulación antes del fin de la difusión' => [
        ['postulacion_inicio_en' => '2026-11-30T08:00'],
        'postulacion_inicio_en',
        'La postulación debe empezar en o después del fin de la difusión en Talento Perú.',
    ],
    'evaluación curricular antes del cierre' => [
        ['curricular_inicio_en' => '2026-12-10T08:00'],
        'curricular_inicio_en',
        'La evaluación curricular debe empezar en o después del cierre de la postulación.',
    ],
    'resultados finales antes de la entrevista' => [
        ['resultados_finales_en' => '2026-12-18T12:00'],
        'resultados_finales_en',
        'La publicación de resultados finales debe ser en o después del fin de la entrevista personal.',
    ],
    'formato inválido' => [
        ['reclamos_inicio_en' => '16/12/2026 08:00'],
        'reclamos_inicio_en',
        'La fecha y la hora van con el formato AAAA-MM-DDTHH:MM.',
    ],
]);

test('el CHECK de MySQL rechaza un cronograma fuera de orden guardado directo con el modelo', function () {
    $municipalidad = Municipalidad::factory()->create();

    expect(fn () => enContextoGlobal(fn () => Convocatoria::factory()->create([
        'tenant_id' => $municipalidad->id,
        'postulacion_inicio_en' => '2026-12-10 13:00:00',
        'postulacion_cierre_en' => '2026-12-01 05:00:00',
    ])))->toThrow(QueryException::class);

    expect(fn () => enContextoGlobal(fn () => Convocatoria::factory()->create([
        'tenant_id' => $municipalidad->id,
        'postulacion_cierre_en' => '2026-12-11 05:00:00',
        'curricular_inicio_en' => '2026-12-10 13:00:00',
    ])))->toThrow(QueryException::class);
});

test('una versión desfasada no guarda el cronograma', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    guardarCronograma($municipalidad, $convocatoria, cronogramaDeDiciembre(), version: 7)->assertSessionHasErrors('version');

    expect(convocatoriaFresca($convocatoria)->postulacion_inicio_en)->toBeNull();
});
