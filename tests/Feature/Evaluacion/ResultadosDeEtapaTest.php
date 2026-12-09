<?php

use App\Enums\CargoComite;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Services\MunicipalidadActual;
use App\Services\ResultadosDeEtapa;

// Rojo esperado hasta T481: ResultadosDeEtapa, etapa curricular (R-103). Las demás etapas llegan
// con T524 (avance de la entrevista), T533 (finales) y T567 (entrevista publicada).

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1, 2]);
    [$this->puesto1, $this->puesto2] = puestosDeLaConvocatoria($this->convocatoria);
    miembroVigenteDelComite($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    miembroVigenteDelComite($this->convocatoria, Rol::Evaluador, CargoComite::Vocal);
});

/**
 * Servicio con la municipalidad de la prueba como actual, como en una petición del panel.
 */
function resultadosDeEtapa(): ResultadosDeEtapa
{
    app(MunicipalidadActual::class)->establecer(test()->municipalidad);

    return app(ResultadosDeEtapa::class);
}

/**
 * Instantánea curricular de la convocatoria de la prueba.
 *
 * @return array<string, mixed>
 */
function instantaneaCurricular(): array
{
    return resultadosDeEtapa()->instantanea(test()->convocatoria, EtapaDeResultados::Curricular);
}

/**
 * Evalúa la postulación como apta o no apta con la factory de evaluaciones.
 *
 * @param  array<string, mixed>  $atributos
 */
function evaluarComo(Postulacion $postulacion, string $estado, array $atributos = []): Evaluacion
{
    return enContextoGlobal(fn (): Evaluacion => Evaluacion::factory()->de($postulacion)->{$estado}()->create($atributos));
}

test('la instantánea curricular trae, por puesto y por código, el resultado de cada postulación enviada', function () {
    $a = postulacionEnviadaEn($this->puesto1, ['dni' => '12345678', 'nombres' => 'María Quispe Huamán']);
    $b = postulacionEnviadaEn($this->puesto1, ['dni' => '87654321', 'nombres' => 'Luis Ccahuana Rojas']);
    $c = postulacionEnviadaEn($this->puesto2, ['dni' => '45678912', 'nombres' => 'Rosa Huamán Quispe']);
    evaluarComo($a, 'apta');
    evaluarComo($b, 'noApta');
    evaluarComo($c, 'apta');

    $instantanea = instantaneaCurricular();
    $puestos = collect($instantanea['puestos']);

    expect($instantanea['etapa'])->toBe('curricular')
        ->and($instantanea['convocatoria'])->toBe(['id' => $this->convocatoria->id, 'codigo' => $this->convocatoria->codigo])
        ->and($puestos->pluck('id')->all())->toBe([$this->puesto1->id, $this->puesto2->id])
        ->and($puestos[0]['plazas'])->toBe(1)
        ->and($puestos[1]['plazas'])->toBe(2)
        ->and(collect($puestos[0]['resultados'])->pluck('codigo')->all())->toBe(collect([$a->codigo, $b->codigo])->sort()->values()->all())
        ->and(collect($puestos[1]['resultados'])->pluck('postulacion_id')->all())->toBe([$c->id]);

    $deA = collect($puestos[0]['resultados'])->firstWhere('postulacion_id', $a->id);

    expect($deA['nombres'])->toBe('María Quispe Huamán')
        ->and($deA['dni_parcial'])->toBe('****5678')
        ->and($deA['resultado'])->toBe('apta')
        ->and(json_encode($instantanea))->not->toContain('12345678');
});

test('la instantánea lleva por cada requisito su marca y la observación de los que no cumplen', function () {
    $postulacion = postulacionEnviadaEn($this->puesto1);
    evaluarComo($postulacion, 'noApta');

    $resultado = instantaneaCurricular()['puestos'][0]['resultados'][0];
    $requisitos = requisitosDelPuesto($this->puesto1);

    expect($resultado['resultado'])->toBe('no_apta')
        ->and($resultado['requisitos'])->toHaveCount(2)
        ->and($resultado['requisitos'][0])->toBe([
            'requisito_id' => $requisitos[0]->id,
            'grupo' => 'formacion',
            'texto' => 'Requisito 1 del puesto 1',
            'cumple' => false,
            'observacion' => 'No acredita el requisito.',
        ])
        ->and($resultado['requisitos'][1]['cumple'])->toBeTrue()
        ->and($resultado['requisitos'][1]['observacion'])->toBeNull();
});

test('la instantánea lleva la decisión de cada bonificación decidida, con su observación', function () {
    $postulacion = postulacionEnviadaEn($this->puesto1);
    evaluarComo($postulacion, 'apta', [
        'discapacidad_aceptada' => false,
        'discapacidad_observacion' => 'El certificado no es del CONADIS.',
        'ffaa_aceptada' => true,
    ]);

    expect(instantaneaCurricular()['puestos'][0]['resultados'][0]['bonificaciones'])->toBe([
        ['tipo' => 'discapacidad', 'aceptada' => false, 'observacion' => 'El certificado no es del CONADIS.'],
        ['tipo' => 'ffaa', 'aceptada' => true, 'observacion' => null],
    ]);
});

test('la instantánea no incluye las retiradas ni las postulaciones de otra municipalidad', function () {
    $enviada = postulacionEnviadaEn($this->puesto1);
    enContextoGlobal(fn () => Postulacion::factory()->de($this->puesto1)->retirada()->create());
    $otra = Municipalidad::factory()->create();
    $otraConvocatoria = convocatoriaEnEvaluacion($otra);
    postulacionEnviadaEn(puestosDeLaConvocatoria($otraConvocatoria)[0]);

    $ids = collect(instantaneaCurricular()['puestos'])->flatMap(fn (array $puesto): array => collect($puesto['resultados'])->pluck('postulacion_id')->all())->all();

    expect($ids)->toBe([$enviada->id]);
});

test('la instantánea lleva el comité vigente con su cargo y su resolución, y no el reemplazado', function () {
    miembroVigenteDelComite($this->convocatoria, Rol::Evaluador, CargoComite::Secretario, reemplazado: true);

    $comite = instantaneaCurricular()['comite'];

    expect($comite)->toHaveCount(2)
        ->and(collect($comite)->pluck('cargo')->sort()->values()->all())->toBe(['presidente', 'vocal'])
        ->and($comite[0])->toHaveKeys(['nombre', 'cargo', 'resolucion_numero', 'resolucion_fecha'])
        ->and($comite[0]['resolucion_numero'])->toBe('Resolución de Gerencia Municipal N.° 045-2026-GM');
});

test('la huella es estable con otro orden de claves y cambia al cambiar una marca', function () {
    $postulacion = postulacionEnviadaEn($this->puesto1);
    $evaluacion = evaluarComo($postulacion, 'apta');
    $instantanea = instantaneaCurricular();
    $huella = resultadosDeEtapa()->huella($instantanea);

    expect($huella)->toMatch('/^[0-9a-f]{64}$/')
        ->and(resultadosDeEtapa()->huella(array_reverse($instantanea, true)))->toBe($huella)
        ->and(resultadosDeEtapa()->huella(instantaneaCurricular()))->toBe($huella);

    enContextoGlobal(fn () => MarcaRequisito::query()->where('evaluacion_id', $evaluacion->id)->orderBy('id')->first()
        ->forceFill(['cumple' => false, 'observacion' => 'Falta el título.'])->save());

    expect(resultadosDeEtapa()->huella(instantaneaCurricular()))->not->toBe($huella);
});

test('completa cuenta por puesto las postulaciones sin evaluar o en curso', function () {
    $a = postulacionEnviadaEn($this->puesto1);
    postulacionEnviadaEn($this->puesto1);
    $c = postulacionEnviadaEn($this->puesto2);
    evaluarComo($a, 'apta');
    evaluarComo($c, 'enCurso');

    $avance = resultadosDeEtapa()->completa($this->convocatoria, EtapaDeResultados::Curricular);

    expect($avance->total)->toBe(3)
        ->and($avance->evaluadas)->toBe(1)
        ->and($avance->faltan())->toBe(2)
        ->and($avance->completa())->toBeFalse()
        ->and($avance->porPuesto[$this->puesto1->id])->toMatchArray(['cargo' => 'Puesto 1', 'total' => 2, 'evaluadas' => 1])
        ->and($avance->porPuesto[$this->puesto2->id])->toMatchArray(['cargo' => 'Puesto 2', 'total' => 1, 'evaluadas' => 0])
        ->and($avance->mensajeDeFaltantes())->toBe('Faltan 2 postulaciones: 1 del puesto Puesto 1 y 1 del puesto Puesto 2.');
});

test('completa con una sola postulación faltante usa el singular, y con todas evaluadas está completa', function () {
    $a = postulacionEnviadaEn($this->puesto1);
    $b = postulacionEnviadaEn($this->puesto1);
    evaluarComo($a, 'apta');

    expect(resultadosDeEtapa()->completa($this->convocatoria, EtapaDeResultados::Curricular)->mensajeDeFaltantes())
        ->toBe('Falta 1 postulación del puesto Puesto 1.');

    evaluarComo($b, 'noApta');

    $avance = resultadosDeEtapa()->completa($this->convocatoria, EtapaDeResultados::Curricular);

    expect($avance->completa())->toBeTrue()
        ->and($avance->faltan())->toBe(0)
        ->and($avance->mensajeDeFaltantes())->toBe('');
});

test('una convocatoria sin postulaciones enviadas no está completa: no hay nada que firmar', function () {
    $avance = resultadosDeEtapa()->completa($this->convocatoria, EtapaDeResultados::Curricular);

    expect($avance->total)->toBe(0)
        ->and($avance->completa())->toBeFalse();
});

test('la última acta es vigente solo si su huella coincide con la de los resultados actuales', function () {
    $postulacion = postulacionEnviadaEn($this->puesto1);
    $evaluacion = evaluarComo($postulacion, 'apta');
    $huella = resultadosDeEtapa()->huella(instantaneaCurricular());
    $acta = enContextoGlobal(fn (): Acta => Acta::factory()->de($this->convocatoria)->create(['etapa' => 'curricular', 'numero' => 1, 'huella_resultados' => $huella]));

    expect(resultadosDeEtapa()->actaVigente($this->convocatoria, EtapaDeResultados::Curricular)?->id)->toBe($acta->id);

    enContextoGlobal(fn () => MarcaRequisito::query()->where('evaluacion_id', $evaluacion->id)->orderBy('id')->first()
        ->forceFill(['cumple' => false, 'observacion' => 'Falta el título.'])->save());

    expect(resultadosDeEtapa()->actaVigente($this->convocatoria, EtapaDeResultados::Curricular))->toBeNull();
});

test('solo cuenta la acta de mayor número: una anterior que coincidiera no sirve', function () {
    postulacionEnviadaEn($this->puesto1);
    $huella = resultadosDeEtapa()->huella(instantaneaCurricular());
    enContextoGlobal(function () use ($huella): void {
        Acta::factory()->de($this->convocatoria)->create(['etapa' => 'curricular', 'numero' => 1, 'huella_resultados' => $huella]);
        Acta::factory()->de($this->convocatoria)->create(['etapa' => 'curricular', 'numero' => 2, 'huella_resultados' => str_repeat('b', 64)]);
    });

    expect(resultadosDeEtapa()->actaVigente($this->convocatoria, EtapaDeResultados::Curricular))->toBeNull()
        ->and(resultadosDeEtapa()->actaVigente($this->convocatoria, EtapaDeResultados::Finales))->toBeNull();
});
