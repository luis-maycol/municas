<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\ResultadoPublicado;
use App\Services\MunicipalidadActual;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// Resultados finales (FR-014 a FR-019, FR-024, FR-029): pesos 40/60, entrevista con máximo 50 y mínimo
// 30. Caso 1 de R-102 con una plaza: 45, 40 y 31 puntos dan 94,00, 88,00 y 77,20. Los plazos se fijan
// respecto de la hora de la BD, nunca con travelTo() (Principio II).

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1, 1]);
    [$this->puesto, $this->otroPuesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    abrirLosFinales($this->convocatoria);
});

/**
 * Filas de los finales de un puesto, por código de postulación.
 *
 * @return array<string, array<string, mixed>>
 */
function filasDeFinales(array $props, int $indiceDePuesto = 0): array
{
    return collect($props['puestos'][$indiceDePuesto]['resultados'])->keyBy('codigo')->all();
}

test('con una entrevista apta sin registrar, finales.index trae el bloqueo con cuántas faltan y no calcula', function () {
    evaluarConEntrevista(postulacionEnviadaEn($this->puesto), 4500);
    evaluarPostulacionComo(postulacionEnviadaEn($this->puesto), 'apta');

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria));

    expect($props['bloqueo'])->toContain('Falta 1 postulación')
        ->and($props['avance'])->toBe(['registradas' => 1, 'total' => 2])
        ->and($props['puestos'][0]['resultados'])->toBe([])
        ->and($props['empates'])->toBe([])
        ->and($props['puede_desempatar'])->toBeFalse();
});

test('el caso 1 de R-102 da 94,00, 88,00 y 77,20 con ganador, accesitario y aprobado no seleccionado', function () {
    $primero = postulacionEnviadaEn($this->puesto, ['nombres' => 'Ana Quispe']);
    $segundo = postulacionEnviadaEn($this->puesto, ['nombres' => 'Beto Rojas']);
    $tercero = postulacionEnviadaEn($this->puesto, ['nombres' => 'Carla Soto']);
    evaluarConEntrevista($primero, 4500);
    evaluarConEntrevista($segundo, 4000);
    evaluarConEntrevista($tercero, 3100);

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria));
    $filas = filasDeFinales($props);

    expect($props['bloqueo'])->toBeNull()
        ->and(array_column($props['puestos'][0]['resultados'], 'codigo'))->toBe([$primero->codigoVisible(), $segundo->codigoVisible(), $tercero->codigoVisible()])
        ->and($filas[$primero->codigoVisible()])->toMatchArray(['orden_merito' => 1, 'entrevista' => 4500, 'total' => 9400, 'final' => 9400, 'condicion' => 'ganador', 'condicion_etiqueta' => 'Ganador'])
        ->and($filas[$segundo->codigoVisible()])->toMatchArray(['orden_merito' => 2, 'total' => 8800, 'final' => 8800, 'condicion' => 'accesitario'])
        ->and($filas[$tercero->codigoVisible()])->toMatchArray(['orden_merito' => 3, 'total' => 7720, 'final' => 7720, 'condicion' => 'aprobado_no_seleccionado'])
        ->and((array) $filas[$primero->codigoVisible()]['bonificaciones'])->toBe([])
        ->and($props['puestos'][0]['desierto'])->toBeFalse()
        ->and($props['puestos'][1]['desierto'])->toBeTrue()
        ->and($props['desierto'])->toBeFalse();
});

test('una bonificación aceptada suma su porcentaje de ley; la no aceptada, la no declarada o la no activa no suman', function () {
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($this->convocatoria->id)->update(['bonificacion_discapacidad' => true, 'bonificacion_ffaa' => false]));

    $lider = postulacionEnviadaEn($this->puesto);
    $conBonificacion = postulacionEnviadaEn($this->puesto);
    $rechazada = postulacionEnviadaEn($this->puesto);
    $noActiva = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($lider, 4500);
    evaluarConEntrevista($conBonificacion, 3100, ['discapacidad_aceptada' => true]);
    evaluarConEntrevista($rechazada, 3100, ['discapacidad_aceptada' => false, 'discapacidad_observacion' => 'No presenta el certificado.']);
    evaluarConEntrevista($noActiva, 3100, ['ffaa_aceptada' => true]);

    $filas = filasDeFinales(propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria)));

    expect($filas[$conBonificacion->codigoVisible()])->toMatchArray(['total' => 7720, 'final' => 8878, 'orden_merito' => 2])
        ->and((array) $filas[$conBonificacion->codigoVisible()]['bonificaciones'])->toBe(['discapacidad' => 1158])
        ->and($filas[$rechazada->codigoVisible()])->toMatchArray(['total' => 7720, 'final' => 7720])
        ->and($filas[$noActiva->codigoVisible()])->toMatchArray(['total' => 7720, 'final' => 7720])
        ->and((array) $filas[$rechazada->codigoVisible()]['bonificaciones'])->toBe([]);
});

test('con dos plazas y tres aprobados hay dos ganadores y un accesitario; quien no aprobó va sin orden de mérito y un puesto sin aprobados es desierto', function () {
    enContextoGlobal(fn () => $this->puesto->forceFill(['plazas' => 2])->save());

    $aprobados = [
        postulacionEnviadaEn($this->puesto),
        postulacionEnviadaEn($this->puesto),
        postulacionEnviadaEn($this->puesto),
    ];
    evaluarConEntrevista($aprobados[0], 4500);
    evaluarConEntrevista($aprobados[1], 4000);
    evaluarConEntrevista($aprobados[2], 3100);

    $desaprobado = postulacionEnviadaEn($this->otroPuesto);
    $ausente = postulacionEnviadaEn($this->otroPuesto);
    $noApto = postulacionEnviadaEn($this->otroPuesto);
    evaluarConEntrevista($desaprobado, 2000);
    evaluarSinPresentarse($ausente);
    evaluarPostulacionComo($noApto, 'noApta');

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria));
    $primero = filasDeFinales($props, 0);
    $segundo = filasDeFinales($props, 1);

    expect(array_column($primero, 'condicion'))->toBe(['ganador', 'ganador', 'accesitario'])
        ->and($props['puestos'][0]['desierto'])->toBeFalse()
        ->and($props['puestos'][1]['desierto'])->toBeTrue()
        ->and($segundo[$desaprobado->codigoVisible()])->toMatchArray(['condicion' => 'desaprobado', 'orden_merito' => null, 'total' => null, 'final' => null])
        ->and($segundo[$ausente->codigoVisible()])->toMatchArray(['condicion' => 'no_se_presento', 'orden_merito' => null])
        ->and($segundo[$noApto->codigoVisible()])->toMatchArray(['condicion' => 'no_apto', 'orden_merito' => null, 'condicion_etiqueta' => 'No apto'])
        ->and($props['desierto'])->toBeFalse();
});

test('un empate persistente que cruza el límite de ganadores impide generar el acta de finales y la pantalla lo señala', function () {
    $uno = postulacionEnviadaEn($this->puesto);
    $otro = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($uno, 4500);
    evaluarConEntrevista($otro, 4500);

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria));

    expect($props['empates'])->toHaveCount(1)
        ->and($props['empates'][0]['cruza_limite'])->toBeTrue()
        ->and(array_column($props['empates'][0]['postulaciones'], 'codigo'))->toEqualCanonicalizing([$uno->codigoVisible(), $otro->codigoVisible()])
        ->and(array_column($props['puestos'][0]['resultados'], 'empatado'))->toBe([true, true])
        ->and($props['puede_desempatar'])->toBeTrue();

    generarActaComo($this->rrhh, $this->convocatoria, ['etapa' => 'finales'])->assertSessionHasErrors('etapa');

    expect(session('errors')->first('etapa'))->toContain('empate')
        ->and(ultimaActaDeEtapa($this->convocatoria, 'finales'))->toBeNull();

    $panel = propsDeInertia(verEvaluacionComo($this->rrhh, 'evaluacion.index', $this->convocatoria))['etapas'][1];

    expect($panel['etapa'])->toBe('finales')
        ->and($panel['puede']['generar_acta'])->toBeFalse()
        ->and($panel['motivos']['generar_acta'])->toContain('empate');
});

test('un empate dentro del mismo grupo (aprobados no seleccionados) no impide generar el acta', function () {
    foreach ([4500, 4000, 3100, 3100] as $suma) {
        evaluarConEntrevista(postulacionEnviadaEn($this->puesto), $suma);
    }

    generarActaComo($this->rrhh, $this->convocatoria, ['etapa' => 'finales'])->assertSessionHasNoErrors();

    expect(ultimaActaDeEtapa($this->convocatoria, 'finales'))->toBeInstanceOf(Acta::class);
});

test('publicar los finales exige el plazo con inicio posterior a la hora de la BD y la pantalla propone el día siguiente de 08:00 a 11:59', function () {
    evaluarConEntrevista(postulacionEnviadaEn($this->puesto), 4500);
    evaluarConEntrevista(postulacionEnviadaEn($this->puesto), 3100);
    generarActaComo($this->rrhh, $this->convocatoria, ['etapa' => 'finales'])->assertSessionHasNoErrors();
    $acta = ultimaActaDeEtapa($this->convocatoria, 'finales');
    conEscaneoVerificado($acta);
    $base = ['etapa' => 'finales', 'acta_id' => $acta->id];

    publicarComo($this->rrhh, $this->convocatoria, $base)->assertSessionHasErrors('reclamos_inicio');
    publicarComo($this->rrhh, $this->convocatoria, [...$base, ...plazoDeFinales(inicioEnHoras: -1)])->assertSessionHasErrors('reclamos_inicio');
    publicarComo($this->rrhh, $this->convocatoria, [...$base, 'reclamos_inicio' => 'mañana', 'reclamos_fin' => 'luego'])->assertSessionHasErrors(['reclamos_inicio', 'reclamos_fin']);

    $plazo = plazoDeFinales();
    publicarComo($this->rrhh, $this->convocatoria, [...$base, 'reclamos_inicio' => $plazo['reclamos_fin'], 'reclamos_fin' => $plazo['reclamos_inicio']])->assertSessionHasErrors('reclamos_fin');

    expect(consultarSinAislamiento(fn () => Publicacion::query()->where('etapa', 'finales')->count()))->toBe(0);

    publicarComo($this->rrhh, $this->convocatoria, [...$base, ...$plazo])->assertSessionHasNoErrors();

    $publicacion = consultarSinAislamiento(fn (): Publicacion => Publicacion::query()->where('etapa', 'finales')->firstOrFail());
    $enLima = fn (string $texto): CarbonImmutable => CarbonImmutable::createFromFormat('Y-m-d\TH:i', $texto, 'America/Lima');

    expect($publicacion->numero)->toBe(1)
        ->and($publicacion->reclamos_inicio_en->eq($enLima($plazo['reclamos_inicio'])))->toBeTrue()
        ->and($publicacion->reclamos_fin_en->eq($enLima($plazo['reclamos_fin'])->addMinute()))->toBeTrue();

    $sugerido = propsDeInertia(verEvaluacionComo($this->rrhh, 'evaluacion.index', $this->convocatoria))['etapas'][1]['plazo_sugerido'];
    $manana = horaDeLaBd()->setTimezone('America/Lima')->addDay();

    expect($sugerido)->toBe(['inicio' => $manana->setTime(8, 0)->format('Y-m-d\TH:i'), 'fin' => $manana->setTime(11, 59)->format('Y-m-d\TH:i')]);
});

test('publicar los finales congela el orden de mérito, los puntajes y quién puede reclamar, y la página pública los muestra', function () {
    $ganador = postulacionEnviadaEn($this->puesto, ['nombres' => 'Ana Quispe']);
    $segundo = postulacionEnviadaEn($this->puesto, ['nombres' => 'Beto Rojas']);
    $noApto = postulacionEnviadaEn($this->otroPuesto);
    evaluarConEntrevista($ganador, 4500);
    evaluarConEntrevista($segundo, 4000);
    evaluarPostulacionComo($noApto, 'noApta');

    $publicacion = publicarLosFinales($this->convocatoria, $this->rrhh);
    $filas = consultarSinAislamiento(fn () => ResultadoPublicado::query()->where('publicacion_id', $publicacion->id)->get()->keyBy('codigo'));

    expect($filas[$ganador->codigo])->toMatchArray(['resultado' => 'ganador', 'orden_merito' => 1, 'puede_reclamar' => true])
        ->and($filas[$ganador->codigo]->publico)->toMatchArray(['entrevista' => 4500, 'total' => 9400, 'final' => 9400])
        ->and($filas[$segundo->codigo])->toMatchArray(['resultado' => 'accesitario', 'orden_merito' => 2])
        ->and($filas[$noApto->codigo])->toMatchArray(['resultado' => 'no_apto', 'orden_merito' => null, 'puede_reclamar' => false]);

    auth()->logout();
    app(MunicipalidadActual::class)->limpiar();

    $this->get(route('portal.resultados.show', [$this->municipalidad->slug, $this->convocatoria->id, 'etapa' => 'finales']))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('portal/resultados', false)
            ->where('etapa_actual', 'finales')
            ->where('puestos.0.desierto', false)
            ->where('puestos.1.desierto', true)
            ->where('resultados.data.0.codigo', $ganador->codigo)
            ->where('resultados.data.0.resultado_etiqueta', 'Ganador')
            ->where('resultados.data.0.orden_merito', 1)
            ->where('resultados.data.0.publico.total', 9400)
            ->where('resultados.data.0.publico.final', 9400)
            ->where('resultados.data.1.resultado_etiqueta', 'Accesitario'));
});
