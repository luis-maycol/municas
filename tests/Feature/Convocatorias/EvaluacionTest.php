<?php

use App\Enums\TipoEtapaEvaluacion;
use App\Models\Convocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Municipalidad;
use Illuminate\Database\QueryException;

// Rojo esperado hasta T312: EtapaEvaluacion (T308, T309), GuardarEvaluacion y la ruta
// rrhh.evaluacion.update (US2-4; FR-011, FR-012).

/**
 * @param  array<string, mixed>  $cambios  claves con punto, p. ej. `etapas.curricular.peso_porcentaje`
 * @return array<string, mixed>
 */
function datosDeEvaluacion(int $version = 1, array $cambios = []): array
{
    $datos = [
        'etapas' => [
            'curricular' => ['peso_porcentaje' => 60, 'puntaje_maximo' => '100', 'puntaje_minimo' => '60'],
            'entrevista' => ['peso_porcentaje' => 40, 'puntaje_maximo' => '100', 'puntaje_minimo' => '70.50'],
        ],
        'version' => $version,
    ];

    foreach ($cambios as $clave => $valor) {
        data_set($datos, $clave, $valor);
    }

    return $datos;
}

/**
 * @return array<string, array{peso: int, maximo: string, minimo: string}>
 */
function etapasDe(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => EtapaEvaluacion::query()
        ->where('convocatoria_id', $convocatoria->id)
        ->get()
        ->mapWithKeys(fn (EtapaEvaluacion $etapa): array => [$etapa->tipo->value => [
            'peso' => $etapa->peso_porcentaje,
            'maximo' => $etapa->puntaje_maximo,
            'minimo' => $etapa->puntaje_minimo,
        ]])
        ->sortKeys()
        ->all());
}

test('guarda el peso y los puntajes de las dos etapas evaluables', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);

    $this->actingAs($rrhh)
        ->put(route('rrhh.evaluacion.update', [$municipalidad, $convocatoria]), datosDeEvaluacion())
        ->assertSessionHasNoErrors();

    expect(etapasDe($convocatoria))->toBe([
        'curricular' => ['peso' => 60, 'maximo' => '100.00', 'minimo' => '60.00'],
        'entrevista' => ['peso' => 40, 'maximo' => '100.00', 'minimo' => '70.50'],
    ]);

    // Guardar otra vez actualiza las mismas dos filas, sin duplicarlas.
    $this->actingAs($rrhh)
        ->put(route('rrhh.evaluacion.update', [$municipalidad, $convocatoria]), datosDeEvaluacion(2, [
            'etapas.curricular.peso_porcentaje' => 50,
            'etapas.entrevista.peso_porcentaje' => 50,
        ]))
        ->assertSessionHasNoErrors();

    expect(etapasDe($convocatoria)['curricular']['peso'])->toBe(50)
        ->and(consultarSinAislamiento(fn (): int => EtapaEvaluacion::query()->count()))->toBe(2)
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(3)
        ->and(auditoriasDe('convocatoria.editada'))->toHaveCount(2)
        ->and(auditoriasDe('convocatoria.editada')[0]->detalle['seccion'])->toBe('evaluacion');
});

test('las bonificaciones vienen activas por defecto y se pueden apagar', function () {
    $municipalidad = Municipalidad::factory()->create();
    $rrhh = rrhhDeConvocatorias($municipalidad);

    $this->actingAs($rrhh)
        ->post(route('rrhh.convocatorias.store', $municipalidad), ['codigo' => 'CAS 010-2026', 'objeto' => 'Objeto.'])
        ->assertSessionHasNoErrors();

    $convocatoria = consultarSinAislamiento(fn (): Convocatoria => Convocatoria::query()->sole());

    expect($convocatoria->bonificacion_discapacidad)->toBeTrue()
        ->and($convocatoria->bonificacion_ffaa)->toBeTrue();

    $this->actingAs($rrhh)
        ->put(route('rrhh.evaluacion.update', [$municipalidad, $convocatoria]), [
            ...datosDeEvaluacion(),
            'bonificacion_discapacidad' => false,
            'bonificacion_ffaa' => '0',
        ])
        ->assertSessionHasNoErrors();

    expect(convocatoriaFresca($convocatoria)->bonificacion_discapacidad)->toBeFalse()
        ->and(convocatoriaFresca($convocatoria)->bonificacion_ffaa)->toBeFalse();
});

test('se rechaza una configuración inválida con el error en su campo', function (array $cambios, string $campo, string $mensaje) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.evaluacion.update', [$municipalidad, $convocatoria]), datosDeEvaluacion(1, $cambios))
        ->assertSessionHasErrors([$campo => $mensaje]);

    expect(etapasDe($convocatoria))->toBe([])
        ->and(convocatoriaFresca($convocatoria)->version)->toBe(1);
})->with([
    'pesos que suman 90' => [
        ['etapas.entrevista.peso_porcentaje' => 30],
        'etapas',
        'Los pesos de la evaluación curricular y de la entrevista personal deben sumar 100 %.',
    ],
    'pesos que suman 110' => [
        ['etapas.curricular.peso_porcentaje' => 70],
        'etapas',
        'Los pesos de la evaluación curricular y de la entrevista personal deben sumar 100 %.',
    ],
    'mínimo mayor que el máximo' => [
        ['etapas.curricular.puntaje_minimo' => '101'],
        'etapas.curricular.puntaje_minimo',
        'El puntaje mínimo aprobatorio no puede ser mayor que el puntaje máximo.',
    ],
    'máximo 0' => [
        ['etapas.entrevista.puntaje_maximo' => '0', 'etapas.entrevista.puntaje_minimo' => '0'],
        'etapas.entrevista.puntaje_maximo',
        'El puntaje máximo debe ser mayor que 0.',
    ],
    'mínimo negativo' => [
        ['etapas.entrevista.puntaje_minimo' => '-1'],
        'etapas.entrevista.puntaje_minimo',
        'El puntaje va con a lo sumo dos decimales, entre 0 y 999.99.',
    ],
]);

test('el CHECK de MySQL impide un mínimo mayor que el máximo guardado directo', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    expect(fn () => enContextoGlobal(fn () => EtapaEvaluacion::factory()->de($convocatoria)->create([
        'tipo' => TipoEtapaEvaluacion::Curricular,
        'puntaje_maximo' => '50',
        'puntaje_minimo' => '60',
    ])))->toThrow(QueryException::class);
});
