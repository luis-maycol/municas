<?php

use App\Actions\Convocatorias\CambiarEtapasPosteriores;
use App\Actions\Convocatorias\GuardaDeConvocatoria;
use App\Enums\EstadoConvocatoria;
use App\Enums\TipoComunicado;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Services\CronogramaDeLima;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T319: edición con fe de erratas en una convocatoria publicada antes del
// inicio de la postulación, y nada fijo desde el inicio (US2-10; FR-006, FR-006a, R-73).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Datos del formulario del único puesto de la convocatoria, con cambios.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function formularioDelPuesto(Puesto $puesto, int $version, array $cambios = []): array
{
    $puesto->loadMissing('requisitos');

    return [
        'cargo' => $puesto->cargo,
        'unidad_organica' => $puesto->unidad_organica,
        'plazas' => $puesto->plazas,
        'remuneracion' => solesDe($puesto->remuneracion_centimos),
        'lugar_prestacion' => $puesto->lugar_prestacion,
        'duracion_contrato' => $puesto->duracion_contrato,
        'requisitos' => $puesto->requisitos->map(fn ($requisito): array => [
            'id' => $requisito->id,
            'grupo' => $requisito->grupo->value,
            'descripcion' => $requisito->descripcion,
        ])->all(),
        'version' => $version,
        ...$cambios,
    ];
}

function unicoPuestoDe(Convocatoria $convocatoria): Puesto
{
    return consultarSinAislamiento(fn (): Puesto => Puesto::query()->where('convocatoria_id', $convocatoria->id)->with('requisitos')->sole());
}

/**
 * Único puesto con una remuneración inicial fija y distinta de los S/ 3000 que envían las
 * pruebas: la factory la elige al azar y, si coincidiera, el cambio no sería un cambio.
 */
function puestoConRemuneracionInicial(Convocatoria $convocatoria, int $centimos = 250000): Puesto
{
    consultarSinAislamiento(fn (): bool => unicoPuestoDe($convocatoria)->forceFill(['remuneracion_centimos' => $centimos])->save());

    return unicoPuestoDe($convocatoria);
}

/**
 * @return list<Comunicado>
 */
function comunicadosDe(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => Comunicado::query()->where('convocatoria_id', $convocatoria->id)->orderBy('id')->get()->all());
}

test('publicada antes del inicio: editar un puesto sin fe de erratas da 422', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $puesto = puestoConRemuneracionInicial($convocatoria);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->patch(route('rrhh.puestos.update', [$municipalidad, $convocatoria, $puesto]), formularioDelPuesto($puesto, $convocatoria->version, ['remuneracion' => '3000']))
        ->assertSessionHasErrors(['fe_de_erratas' => 'La convocatoria está publicada: el cambio necesita el texto de la fe de erratas, que se publica con él.']);

    expect(unicoPuestoDe($convocatoria)->remuneracion_centimos)->toBe($puesto->remuneracion_centimos)
        ->and(comunicadosDe($convocatoria))->toBe([])
        ->and(convocatoriaFresca($convocatoria)->version)->toBe($convocatoria->version);
});

test('con la fe de erratas el cambio se guarda, se publica el comunicado y se audita el antes y el después', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $puesto = puestoConRemuneracionInicial($convocatoria);
    $rrhh = rrhhDeConvocatorias($municipalidad);
    $texto = 'Se corrige la remuneración mensual del puesto de Asistente administrativo.';

    $this->actingAs($rrhh)
        ->patch(route('rrhh.puestos.update', [$municipalidad, $convocatoria, $puesto]), formularioDelPuesto($puesto, $convocatoria->version, [
            'remuneracion' => '3000',
            'fe_de_erratas' => $texto,
        ]))
        ->assertSessionHasNoErrors();

    $comunicados = comunicadosDe($convocatoria);

    expect(unicoPuestoDe($convocatoria)->remuneracion_centimos)->toBe(300000)
        ->and(convocatoriaFresca($convocatoria)->estado)->toBe(EstadoConvocatoria::Publicada)
        ->and($comunicados)->toHaveCount(1)
        ->and($comunicados[0]->tipo)->toBe(TipoComunicado::FeDeErratas)
        ->and($comunicados[0]->titulo)->toBe('Fe de erratas: puestos')
        ->and($comunicados[0]->texto)->toBe($texto)
        ->and($comunicados[0]->publicado_por)->toBe($rrhh->id)
        ->and($comunicados[0]->publicado_en)->not->toBeNull();

    $auditoria = auditoriasDe('convocatoria.editada');

    expect($auditoria)->toHaveCount(1)
        ->and($auditoria[0]->detalle['antes'])->toBe(['remuneracion_centimos' => $puesto->remuneracion_centimos])
        ->and($auditoria[0]->detalle['despues'])->toBe(['remuneracion_centimos' => 300000])
        ->and($auditoria[0]->detalle['fe_de_erratas_id'])->toBe($comunicados[0]->id)
        ->and(json_encode($auditoria[0]->detalle))->not->toContain($texto);
});

test('las demás secciones también exigen la fe de erratas: datos, cronograma y evaluación', function (Closure $peticion) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);

    $peticion($this->actingAs(rrhhDeConvocatorias($municipalidad)), $municipalidad, $convocatoria)
        ->assertSessionHasErrors('fe_de_erratas');

    expect(comunicadosDe($convocatoria))->toBe([]);
})->with([
    'datos' => [fn ($prueba, Municipalidad $municipalidad, Convocatoria $convocatoria) => $prueba->patch(route('rrhh.convocatorias.update', [$municipalidad, $convocatoria]), [
        'codigo' => $convocatoria->codigo,
        'objeto' => 'Objeto corregido.',
        'bonificacion_discapacidad' => true,
        'bonificacion_ffaa' => true,
        'version' => $convocatoria->version,
    ])],
    'cronograma' => [fn ($prueba, Municipalidad $municipalidad, Convocatoria $convocatoria) => $prueba->put(
        route('rrhh.cronograma.update', [$municipalidad, $convocatoria]),
        [...cronogramaDeLima(horaDeLaBd()), 'version' => $convocatoria->version],
    )],
    'evaluación' => [fn ($prueba, Municipalidad $municipalidad, Convocatoria $convocatoria) => $prueba->put(route('rrhh.evaluacion.update', [$municipalidad, $convocatoria]), [
        'etapas' => [
            'curricular' => ['peso_porcentaje' => 70, 'puntaje_maximo' => '100', 'puntaje_minimo' => '60'],
            'entrevista' => ['peso_porcentaje' => 30, 'puntaje_maximo' => '100', 'puntaje_minimo' => '60'],
        ],
        'version' => $convocatoria->version,
    ])],
]);

test('un cambio que deja la convocatoria incompleta se revierte entero', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $puesto = unicoPuestoDe($convocatoria);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->delete(route('rrhh.puestos.destroy', [$municipalidad, $convocatoria, $puesto]), [
            'version' => $convocatoria->version,
            'fe_de_erratas' => 'Se retira el único puesto.',
        ])
        ->assertSessionHasErrors('faltantes.0');

    expect(unicoPuestoDe($convocatoria)->id)->toBe($puesto->id)
        ->and(comunicadosDe($convocatoria))->toBe([])
        ->and(convocatoriaFresca($convocatoria)->version)->toBe($convocatoria->version)
        ->and(auditoriasDe('convocatoria.editada'))->toBe([]);
});

test('con el inicio ya pasado según la BD, puestos, requisitos, evaluación y documentos se rechazan aunque el estado siga en publicada', function (Closure $peticion) {
    $municipalidad = Municipalidad::factory()->create();
    // El cronograma empezó hace 16 días: la postulación abrió ayer y el comando aún no corrió.
    $convocatoria = publicadaCompleta($municipalidad, desde: horaDeLaBd()->subDays(16));
    puestoConRemuneracionInicial($convocatoria);

    expect($convocatoria->estado)->toBe(EstadoConvocatoria::Publicada);

    $respuesta = $peticion($this->actingAs(rrhhDeConvocatorias($municipalidad)), $municipalidad, $convocatoria);

    $mensaje = 'La postulación ya empezó: los puestos, requisitos, evaluación y documentos quedaron fijos.';

    if ($respuesta->status() === 422) {
        $respuesta->assertJsonValidationErrors(['version' => $mensaje]);
    } else {
        $respuesta->assertSessionHasErrors(['version' => $mensaje]);
    }

    expect(comunicadosDe($convocatoria))->toBe([])
        ->and(convocatoriaFresca($convocatoria)->version)->toBe($convocatoria->version);
})->with([
    'editar puesto' => [fn ($prueba, Municipalidad $municipalidad, Convocatoria $convocatoria) => $prueba->patch(
        route('rrhh.puestos.update', [$municipalidad, $convocatoria, unicoPuestoDe($convocatoria)]),
        formularioDelPuesto(unicoPuestoDe($convocatoria), $convocatoria->version, ['remuneracion' => '3000', 'fe_de_erratas' => 'Cambio tardío.']),
    )],
    'quitar requisitos' => [fn ($prueba, Municipalidad $municipalidad, Convocatoria $convocatoria) => $prueba->patch(
        route('rrhh.puestos.update', [$municipalidad, $convocatoria, unicoPuestoDe($convocatoria)]),
        formularioDelPuesto(unicoPuestoDe($convocatoria), $convocatoria->version, [
            'requisitos' => [['grupo' => 'formacion', 'descripcion' => 'Otro requisito.']],
            'fe_de_erratas' => 'Cambio tardío.',
        ]),
    )],
    'agregar puesto' => [fn ($prueba, Municipalidad $municipalidad, Convocatoria $convocatoria) => $prueba->post(
        route('rrhh.puestos.store', [$municipalidad, $convocatoria]),
        [...formularioDelPuesto(unicoPuestoDe($convocatoria), $convocatoria->version, ['fe_de_erratas' => 'Cambio tardío.']), 'requisitos' => [['grupo' => 'formacion', 'descripcion' => 'Bachiller.']]],
    )],
    'evaluación' => [fn ($prueba, Municipalidad $municipalidad, Convocatoria $convocatoria) => $prueba->put(route('rrhh.evaluacion.update', [$municipalidad, $convocatoria]), [
        'etapas' => [
            'curricular' => ['peso_porcentaje' => 70, 'puntaje_maximo' => '100', 'puntaje_minimo' => '60'],
            'entrevista' => ['peso_porcentaje' => 30, 'puntaje_maximo' => '100', 'puntaje_minimo' => '60'],
        ],
        'version' => $convocatoria->version,
        'fe_de_erratas' => 'Cambio tardío.',
    ])],
    'subir documento' => [fn ($prueba, Municipalidad $municipalidad, Convocatoria $convocatoria) => $prueba->postJson(
        route('rrhh.documentos.store', [$municipalidad, $convocatoria]),
        ['tipo' => 'formato_declaracion', 'nombre' => 'Formato de declaración jurada', 'tamano_bytes' => 1000],
    )],
]);

/*
| Etapas posteriores al cierre (T346, FR-006a, R-73): desde el inicio de la postulación solo
| cambian las fechas desde la evaluación curricular, con un comunicado de cambio de cronograma.
| Rojo esperado hasta T346.
*/

/**
 * Convocatoria completa en postulación: empezó ayer según la hora de la BD.
 */
function enPostulacionParaPosteriores(Municipalidad $municipalidad): Convocatoria
{
    $convocatoria = borradorCompleto($municipalidad, [], horaDeLaBd()->subDays(16));

    enContextoGlobal(fn () => $convocatoria->forceFill(['estado' => EstadoConvocatoria::EnPostulacion, 'publicada_en' => horaDeLaBd()->subDays(16)])->save());

    return convocatoriaFresca($convocatoria);
}

/**
 * Las etapas posteriores corridas `$dias`, como las muestra el formulario, con el texto del
 * comunicado.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDePosteriores(Convocatoria $convocatoria, int $dias = 1, array $cambios = []): array
{
    $cronograma = app(CronogramaDeLima::class);
    $datos = ['texto_comunicado' => 'Se reprograma la evaluación curricular por la cantidad de expedientes recibidos.', 'version' => $convocatoria->version];

    foreach (Convocatoria::POSTERIORES_AL_CIERRE as $campo) {
        $instante = $convocatoria->getAttribute($campo);
        $datos[$campo] = $instante instanceof CarbonImmutable ? $cronograma->paraFormulario($campo, $instante->addDays($dias)) : null;
    }

    return [...$datos, ...$cambios];
}

test('en postulación, las etapas posteriores se cambian con un comunicado de cambio de cronograma', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionParaPosteriores($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.cronograma.posteriores', [$municipalidad, $convocatoria]), datosDePosteriores($convocatoria))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]));

    $actual = convocatoriaFresca($convocatoria);
    $comunicados = comunicadosDe($convocatoria);

    expect($actual?->curricular_inicio_en?->toIso8601String())->toBe($convocatoria->curricular_inicio_en?->addDay()->toIso8601String())
        ->and($actual?->resultados_finales_en?->toIso8601String())->toBe($convocatoria->resultados_finales_en?->addDay()->toIso8601String())
        ->and($actual?->postulacion_cierre_en?->toIso8601String())->toBe($convocatoria->postulacion_cierre_en?->toIso8601String())
        ->and($actual?->postulacion_inicio_en?->toIso8601String())->toBe($convocatoria->postulacion_inicio_en?->toIso8601String())
        ->and($actual?->version)->toBe($convocatoria->version + 1)
        ->and($comunicados)->toHaveCount(1)
        ->and($comunicados[0]->tipo)->toBe(TipoComunicado::CambioCronograma)
        ->and($comunicados[0]->texto)->toBe('Se reprograma la evaluación curricular por la cantidad de expedientes recibidos.');

    $auditoria = auditoriasDe('convocatoria.etapas_posteriores_cambiadas');

    expect($auditoria)->toHaveCount(1)
        ->and($auditoria[0]->detalle['comunicado_id'])->toBe($comunicados[0]->id)
        ->and($auditoria[0]->detalle['campos'])->toEqualCanonicalizing(Convocatoria::POSTERIORES_AL_CIERRE)
        ->and($auditoria[0]->detalle['antes']['curricular_inicio_en'])->toBe($convocatoria->curricular_inicio_en?->toIso8601String());
});

test('el cambio de etapas posteriores exige el texto del comunicado de hasta 5 000 caracteres', function (?string $texto) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionParaPosteriores($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.cronograma.posteriores', [$municipalidad, $convocatoria]), datosDePosteriores($convocatoria, cambios: ['texto_comunicado' => $texto]))
        ->assertSessionHasErrors('texto_comunicado');

    expect(comunicadosDe($convocatoria))->toBe([]);
})->with(['sin texto' => null, 'demasiado largo' => str_repeat('a', 5001)]);

test('el cambio de etapas posteriores no toca el inicio ni el cierre aunque se envíen', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionParaPosteriores($municipalidad);
    $cronograma = app(CronogramaDeLima::class);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.cronograma.posteriores', [$municipalidad, $convocatoria]), datosDePosteriores($convocatoria, cambios: [
            'postulacion_cierre_en' => $cronograma->paraFormulario('postulacion_cierre_en', $convocatoria->postulacion_cierre_en?->subDay()),
            'postulacion_inicio_en' => $cronograma->paraFormulario('postulacion_inicio_en', $convocatoria->postulacion_inicio_en?->addDay()),
        ]))
        ->assertSessionHasNoErrors();

    $actual = convocatoriaFresca($convocatoria);

    expect($actual?->postulacion_cierre_en?->toIso8601String())->toBe($convocatoria->postulacion_cierre_en?->toIso8601String())
        ->and($actual?->postulacion_inicio_en?->toIso8601String())->toBe($convocatoria->postulacion_inicio_en?->toIso8601String());
});

test('la evaluación curricular no puede empezar antes del cierre vigente', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionParaPosteriores($municipalidad);
    $cronograma = app(CronogramaDeLima::class);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.cronograma.posteriores', [$municipalidad, $convocatoria]), datosDePosteriores($convocatoria, 0, [
            'curricular_inicio_en' => $cronograma->paraFormulario('curricular_inicio_en', $convocatoria->postulacion_cierre_en?->subHour()),
        ]))
        ->assertSessionHasErrors('curricular_inicio_en');

    expect(convocatoriaFresca($convocatoria)?->curricular_inicio_en?->toIso8601String())->toBe($convocatoria->curricular_inicio_en?->toIso8601String());
});

test('el cambio de etapas posteriores se rechaza en borrador, antes del inicio y en estados finales', function (Closure $crear, string $mensaje) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = $crear($municipalidad);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.cronograma.posteriores', [$municipalidad, $convocatoria]), datosDePosteriores($convocatoria))
        ->assertSessionHasErrors(['version' => $mensaje]);

    expect(comunicadosDe($convocatoria))->toBe([]);
})->with([
    'borrador' => [fn (Municipalidad $m) => borradorCompleto($m), CambiarEtapasPosteriores::ANTES_DEL_INICIO],
    'publicada antes del inicio' => [fn (Municipalidad $m) => publicadaCompleta($m), CambiarEtapasPosteriores::ANTES_DEL_INICIO],
    'cancelada' => [function (Municipalidad $m) {
        $convocatoria = enPostulacionParaPosteriores($m);
        enContextoGlobal(fn () => $convocatoria->forceFill(['estado' => EstadoConvocatoria::Cancelada, 'cancelada_en' => horaDeLaBd()])->save());

        return convocatoriaFresca($convocatoria);
    }, GuardaDeConvocatoria::NO_EDITABLE],
]);

test('el cambio de etapas posteriores borra la caché del portal', function () {
    config(['municas.cache_convocatorias' => true]);
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = enPostulacionParaPosteriores($municipalidad);
    $detalle = route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]);
    propsDelPortal($detalle);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->put(route('rrhh.cronograma.posteriores', [$municipalidad, $convocatoria]), datosDePosteriores($convocatoria))
        ->assertSessionHasNoErrors();

    expect(array_column(propsDelPortal($detalle)['convocatoria']['comunicados'], 'tipo'))->toBe(['cambio_cronograma']);
});
