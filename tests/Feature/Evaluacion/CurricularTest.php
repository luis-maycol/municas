<?php

use App\Enums\EstadoCurricular;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\CalculadoraDeResultados;
use App\Services\ConfiguracionDeCalculo;
use App\Services\EntradaDeCalculo;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\DB;

// Rojo esperado hasta T490 y T491: evaluación curricular por requisito (FR-002 a FR-009, FR-038).
// La ventana se fija respecto de `SELECT CURRENT_TIMESTAMP(6)`, nunca con travelTo().

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1, 1], requisitos: 3);
    [$this->puesto, $this->otroPuesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->vocal = miembroDelPanel($this->convocatoria);
    $this->postulacion = postulacionEnviadaEn($this->puesto, ['dni' => '45678912', 'nombres' => 'María Quispe Huamán']);
});

/**
 * Evaluación de la postulación leída sin aislamiento, con sus marcas.
 */
function evaluacionDe(Postulacion $postulacion): ?Evaluacion
{
    return consultarSinAislamiento(fn (): ?Evaluacion => Evaluacion::query()->with('marcas')->where('postulacion_id', $postulacion->id)->first());
}

test('la lista muestra las postulaciones enviadas, sin la retirada, con código, nombres, avance y estado', function () {
    $retirada = enContextoGlobal(fn () => Postulacion::factory()->de($this->puesto)->retirada()->create(['postulante_id' => crearPostulante()->id]));
    $enCurso = postulacionEnviadaEn($this->puesto, ['nombres' => 'Luis Ccahuana Rojas']);
    enContextoGlobal(fn () => Evaluacion::factory()->de($enCurso)->enCurso()->create());

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'curricular.index', $this->convocatoria));
    $filas = collect($props['postulaciones']['data'] ?? $props['postulaciones']);

    expect($filas->pluck('codigo')->all())->toContain($this->postulacion->codigoVisible(), $enCurso->codigoVisible())
        ->and($filas->pluck('codigo')->all())->not->toContain($retirada->codigoVisible());

    $fila = $filas->firstWhere('codigo', $enCurso->codigoVisible());

    expect($fila['nombres'])->toBe('Luis Ccahuana Rojas')
        ->and($fila['estado_curricular'])->toBe('en_curso')
        ->and($fila['marcas_hechas'])->toBe(1)
        ->and($fila['marcas_total'])->toBe(3)
        ->and($filas->firstWhere('codigo', $this->postulacion->codigoVisible())['estado_curricular'])->toBe('sin_evaluar');
});

test('todo «cumple» deja la postulación apta', function () {
    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, ['version' => null, 'marcas' => marcasDelPuesto($this->puesto)])
        ->assertSessionHasNoErrors();

    $evaluacion = evaluacionDe($this->postulacion);

    expect($evaluacion->estado_curricular)->toBe(EstadoCurricular::Apta)
        ->and($evaluacion->marcas)->toHaveCount(3)
        ->and($evaluacion->marcas->every(fn (MarcaRequisito $marca): bool => $marca->cumple && $marca->marcado_por === $this->vocal->id))->toBeTrue()
        ->and($evaluacion->version_postulacion_id)->toBe($this->postulacion->refresh()->version_vigente_id)
        ->and($evaluacion->puesto_id)->toBe($this->puesto->id);
});

test('un «no cumple» con observación la deja no apta', function () {
    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => null,
        'marcas' => marcasDelPuesto($this->puesto, [1 => ['cumple' => false, 'observacion' => 'No presenta el título.']]),
    ])->assertSessionHasNoErrors();

    $evaluacion = evaluacionDe($this->postulacion);

    expect($evaluacion->estado_curricular)->toBe(EstadoCurricular::NoApta)
        ->and($evaluacion->marcas->firstWhere('cumple', false)->observacion)->toBe('No presenta el título.');
});

test('«no cumple» sin observación da 422 en el requisito y no guarda nada', function () {
    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => null,
        'marcas' => marcasDelPuesto($this->puesto, [2 => ['cumple' => false, 'observacion' => '  ']]),
    ])->assertSessionHasErrors('marcas.2.observacion');

    expect(evaluacionDe($this->postulacion))->toBeNull()
        ->and(auditoriasDe('evaluacion.marca_registrada'))->toBe([]);
});

test('se puede guardar a medias y queda en curso', function () {
    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => null,
        'marcas' => array_slice(marcasDelPuesto($this->puesto), 0, 1),
    ])->assertSessionHasNoErrors();

    expect(evaluacionDe($this->postulacion)->estado_curricular)->toBe(EstadoCurricular::EnCurso);
});

test('un requisito de otro puesto da 422', function () {
    $ajeno = requisitosDelPuesto($this->otroPuesto)[0];

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => null,
        'marcas' => [['requisito_id' => $ajeno->id, 'cumple' => true, 'observacion' => null]],
    ])->assertSessionHasErrors('marcas.0.requisito_id');

    expect(evaluacionDe($this->postulacion))->toBeNull();
});

test('antes del inicio o desde el fin de la ventana da 422 en plazo con las fechas en hora de Lima', function () {
    $inicio = horaDeLaBd()->addMinutes(10);
    moverCronograma($this->convocatoria, ['curricular_inicio_en' => $inicio, 'curricular_fin_en' => $inicio->addHours(2)]);
    $local = $inicio->setTimezone('America/Lima');

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, ['version' => null, 'marcas' => marcasDelPuesto($this->puesto)])
        ->assertSessionHasErrors(['plazo' => 'La evaluación curricular empieza a las '.$local->format('H:i').' del '.$local->format('d/m/Y').'.']);

    $fin = horaDeLaBd()->subMicrosecond();
    moverCronograma($this->convocatoria, ['curricular_inicio_en' => $fin->subHours(3), 'curricular_fin_en' => $fin]);
    $ultimo = $fin->setTimezone('America/Lima')->subMinute();

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, ['version' => null, 'marcas' => marcasDelPuesto($this->puesto)])
        ->assertSessionHasErrors(['plazo' => 'La evaluación curricular terminó a las '.$ultimo->format('H:i').':59 del '.$ultimo->format('d/m/Y').'.']);

    expect(evaluacionDe($this->postulacion))->toBeNull();
});

test('un evaluador fuera del comité recibe 403 y uno de otra municipalidad, 404', function () {
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad)->conDobleFactor());
    $otra = Municipalidad::factory()->create();
    $rrhhDeOtra = crearUsuarioGlobal(User::factory()->rrhh($otra)->conDobleFactor());
    $datos = ['version' => null, 'marcas' => marcasDelPuesto($this->puesto)];

    guardarCurricularComo($ajeno, $this->convocatoria, $this->postulacion, $datos)->assertForbidden();
    verEvaluacionComo($ajeno, 'curricular.show', $this->convocatoria, [$this->postulacion->id])->assertForbidden();

    $url = rutaDeEvaluacion('curricular.update', $this->convocatoria, [$this->postulacion->id]);
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($rrhhDeOtra)->put($url, $datos)->assertNotFound();

    expect(evaluacionDe($this->postulacion))->toBeNull();
});

test('la postulación de otra convocatoria da 404 con scopeBindings', function () {
    $otraConvocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $deOtra = postulacionEnviadaEn(puestosDeLaConvocatoria($otraConvocatoria)[0]);

    guardarCurricularComo($this->vocal, $this->convocatoria, $deOtra, ['version' => null, 'marcas' => []])->assertNotFound();
    verEvaluacionComo($this->vocal, 'curricular.show', $this->convocatoria, [$deOtra->id])->assertNotFound();
});

test('cada cambio audita con el miembro, el código, el requisito, el valor anterior y el nuevo, sin DNI ni nombres', function () {
    $requisito = requisitosDelPuesto($this->puesto)[0];

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => null,
        'marcas' => [['requisito_id' => $requisito->id, 'cumple' => true, 'observacion' => null]],
    ])->assertSessionHasNoErrors();

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => evaluacionDe($this->postulacion)->version,
        'marcas' => [['requisito_id' => $requisito->id, 'cumple' => false, 'observacion' => 'Sin constancia.']],
    ])->assertSessionHasNoErrors();

    $auditorias = auditoriasDe('evaluacion.marca_registrada');
    $ultima = end($auditorias);

    expect($auditorias)->toHaveCount(2)
        ->and($ultima->actor_id)->toBe($this->vocal->id)
        ->and($ultima->detalle['codigo'])->toBe($this->postulacion->codigo)
        ->and($ultima->detalle['requisito_id'])->toBe($requisito->id)
        ->and($ultima->detalle['antes']['cumple'])->toBeTrue()
        ->and($ultima->detalle['despues']['cumple'])->toBeFalse()
        ->and(json_encode($auditorias))->not->toContain('45678912')->not->toContain('Quispe');
});

test('una postulación apta recibe el máximo de la etapa y una no apta no tiene puntaje', function () {
    $noApta = postulacionEnviadaEn($this->puesto);
    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, ['version' => null, 'marcas' => marcasDelPuesto($this->puesto)]);
    guardarCurricularComo($this->vocal, $this->convocatoria, $noApta, [
        'version' => null,
        'marcas' => marcasDelPuesto($this->puesto, [0 => ['cumple' => false, 'observacion' => 'No cumple.']]),
    ]);

    $entradas = collect([$this->postulacion, $noApta])->map(fn (Postulacion $postulacion): EntradaDeCalculo => new EntradaDeCalculo(
        $postulacion->id, $this->puesto->id, evaluacionDe($postulacion)->estado_curricular === EstadoCurricular::Apta, 3500, false, false, false, null,
    ))->all();
    $resultados = app(CalculadoraDeResultados::class)->calcular(
        new ConfiguracionDeCalculo(40, 60, 10000, 5000, 3000, false, false, [$this->puesto->id => 1]),
        $entradas,
    );

    expect($resultados->resultado($this->postulacion->id)->curricular)->toBe(10000)
        ->and($resultados->resultado($noApta->id)->curricular)->toBeNull();
});

test('una versión sin la declaración de los requisitos igual los muestra, con «Sin declaración del postulante», y se pueden marcar', function () {
    $version = $this->postulacion->refresh()->version_vigente_id;
    $contenido = json_decode((string) DB::table('versiones_postulacion')->where('id', $version)->value('contenido'), true, 512, JSON_THROW_ON_ERROR);
    $requisitos = requisitosDelPuesto($this->puesto);
    $contenido['requisitos'] = [[
        'id' => $requisitos[0]->id,
        'grupo' => $requisitos[0]->grupo->value,
        'texto' => $requisitos[0]->descripcion,
        'declaracion' => 'Cuento con el título.',
        'formaciones' => [],
        'experiencias' => [],
        'sustentos' => [],
    ]];
    DB::table('versiones_postulacion')->where('id', $version)->update(['contenido' => json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'curricular.show', $this->convocatoria, [$this->postulacion->id]));
    $mostrados = collect($props['expediente']['requisitos']);

    expect($mostrados->pluck('id')->all())->toBe(collect($requisitos)->pluck('id')->all())
        ->and($mostrados->pluck('texto')->all())->toBe(collect($requisitos)->pluck('descripcion')->all())
        ->and($mostrados->slice(1)->pluck('declaracion')->unique()->all())->toBe(['Sin declaración del postulante'])
        ->and($mostrados->first()['declaracion'])->not->toBe('Sin declaración del postulante');

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, ['version' => null, 'marcas' => marcasDelPuesto($this->puesto)])
        ->assertSessionHasNoErrors();

    expect(evaluacionDe($this->postulacion)->marcas)->toHaveCount(3);
});

test('abrir una postulación audita expediente.abierto como en la 005', function () {
    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'curricular.show', $this->convocatoria, [$this->postulacion->id]));

    expect($auditoriasDeAbrir = auditoriasDe('expediente.abierto'))->toHaveCount(1)
        ->and($auditoriasDeAbrir[0]->detalle['codigo'])->toBe($this->postulacion->codigo)
        ->and($props['expediente']['identidad']['nombres'])->toBe('María Quispe Huamán')
        ->and($props['evaluacion'])->toBeNull()
        ->and($props['puede_evaluar'])->toBeTrue();
});
