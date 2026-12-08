<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\GeneradorDeActa;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Desempate de los resultados finales (FR-017): solo para postulaciones realmente empatadas, con
// justificación, por el comité vigente y con la hora de la ventana fijada respecto de la BD.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1, 1]);
    [$this->puesto, $this->otroPuesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    $this->ajeno = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad)->conDobleFactor());
    abrirLosFinales($this->convocatoria);

    $this->uno = postulacionEnviadaEn($this->puesto);
    $this->otro = postulacionEnviadaEn($this->puesto);
    $this->tercero = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($this->uno, 4500);
    evaluarConEntrevista($this->otro, 4500);
    evaluarConEntrevista($this->tercero, 4000);
});

/**
 * @param  array<string, mixed>  $datos
 */
function fijarDesempateComo(User $usuario, Convocatoria $convocatoria, array $datos): TestResponse
{
    $url = rutaDeEvaluacion('desempates.update', $convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->put($url, $datos);
}

function evaluacionDeDesempate(Postulacion $postulacion): Evaluacion
{
    return consultarSinAislamiento(fn (): Evaluacion => Evaluacion::query()->where('postulacion_id', $postulacion->id)->firstOrFail());
}

test('el comité fija la prioridad 1..n con su justificación; el empate se resuelve, el orden cambia y se audita', function () {
    fijarDesempateComo($this->vocal, $this->convocatoria, [
        'puesto_id' => $this->puesto->id,
        'orden' => [$this->otro->id, $this->uno->id],
        'justificacion' => 'Mayor experiencia acreditada en el puesto.',
    ])->assertSessionHasNoErrors();

    expect(evaluacionDeDesempate($this->otro))->prioridad_desempate->toBe(1)->justificacion_desempate->toBe('Mayor experiencia acreditada en el puesto.')->version->toBe(2)
        ->and(evaluacionDeDesempate($this->uno)->prioridad_desempate)->toBe(2)
        ->and(evaluacionDeDesempate($this->tercero)->prioridad_desempate)->toBeNull();

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria));
    $filas = $props['puestos'][0]['resultados'];

    expect($props['empates'])->toBe([])
        ->and(array_column($filas, 'codigo'))->toBe([$this->otro->codigoVisible(), $this->uno->codigoVisible(), $this->tercero->codigoVisible()])
        ->and(array_column($filas, 'condicion'))->toBe(['ganador', 'accesitario', 'aprobado_no_seleccionado'])
        ->and(array_column($filas, 'empatado'))->toBe([false, false, false]);

    $auditoria = auditoriasDe('evaluacion.desempate_fijado');

    expect($auditoria)->toHaveCount(1)
        ->and($auditoria[0]->detalle['orden'])->toBe([$this->otro->codigo, $this->uno->codigo])
        ->and(json_encode($auditoria[0]->detalle))->not->toContain('Mayor experiencia');
});

test('el acta de los finales imprime la justificación del desempate', function () {
    fijarDesempateComo($this->vocal, $this->convocatoria, [
        'puesto_id' => $this->puesto->id,
        'orden' => [$this->uno->id, $this->otro->id],
        'justificacion' => 'Sorteo ante el comité según el acta de la sesión.',
    ])->assertSessionHasNoErrors();

    generarActaComo($this->rrhh, $this->convocatoria, ['etapa' => 'finales'])->assertSessionHasNoErrors();

    $html = app(GeneradorDeActa::class)->html(ultimaActaDeEtapa($this->convocatoria, 'finales'));

    expect($html)->toContain('Sorteo ante el comité según el acta de la sesión.')
        ->and($html)->toContain('Resultados finales')
        ->and($html)->toContain('94,00')
        ->and($html)->toContain('Ganador')
        ->and($html)->toContain('Accesitario');
});

test('solo acepta postulaciones realmente empatadas: otras, un grupo incompleto o de otro puesto dan 422 en orden', function (string $caso) {
    $ids = match ($caso) {
        'no empatadas' => [$this->uno->id, $this->tercero->id],
        'grupo incompleto' => [$this->uno->id, $this->otro->id, $this->tercero->id],
        'repetidas' => [$this->uno->id, $this->uno->id],
        'otro puesto' => [$this->uno->id, postulacionEnviadaEn($this->otroPuesto)->id],
    };

    fijarDesempateComo($this->vocal, $this->convocatoria, ['puesto_id' => $this->puesto->id, 'orden' => $ids, 'justificacion' => 'Motivo.'])
        ->assertSessionHasErrors($caso === 'repetidas' ? ['orden.1'] : ['orden']);

    expect(evaluacionDeDesempate($this->uno)->prioridad_desempate)->toBeNull();
})->with(['no empatadas', 'grupo incompleto', 'repetidas', 'otro puesto']);

test('la justificación es obligatoria y de hasta 1 000 caracteres', function () {
    $datos = ['puesto_id' => $this->puesto->id, 'orden' => [$this->uno->id, $this->otro->id]];

    fijarDesempateComo($this->vocal, $this->convocatoria, $datos)->assertSessionHasErrors('justificacion');
    fijarDesempateComo($this->vocal, $this->convocatoria, [...$datos, 'justificacion' => str_repeat('a', 1001)])->assertSessionHasErrors('justificacion');
    fijarDesempateComo($this->vocal, $this->convocatoria, [...$datos, 'justificacion' => str_repeat('a', 1000)])->assertSessionHasNoErrors();

    expect(evaluacionDeDesempate($this->uno)->prioridad_desempate)->toBe(1);
});

test('solo el comité vigente desempata: RRHH que no es miembro y un evaluador ajeno reciben 403', function () {
    $datos = ['puesto_id' => $this->puesto->id, 'orden' => [$this->uno->id, $this->otro->id], 'justificacion' => 'Motivo.'];
    $rrhhAjeno = crearUsuarioGlobal(User::factory()->rrhh($this->municipalidad)->conDobleFactor());

    fijarDesempateComo($this->ajeno, $this->convocatoria, $datos)->assertForbidden();
    fijarDesempateComo($rrhhAjeno, $this->convocatoria, $datos)->assertForbidden();

    expect(evaluacionDeDesempate($this->uno)->prioridad_desempate)->toBeNull();
});

test('con una entrevista sin registrar no se desempata, y con los finales ya publicados tampoco', function () {
    $pendiente = evaluarPostulacionComo(postulacionEnviadaEn($this->otroPuesto), 'apta');
    $datos = ['puesto_id' => $this->puesto->id, 'orden' => [$this->uno->id, $this->otro->id], 'justificacion' => 'Motivo.'];

    fijarDesempateComo($this->vocal, $this->convocatoria, $datos)->assertSessionHasErrors('bloqueo');

    enContextoGlobal(fn () => Evaluacion::query()->whereKey($pendiente->id)->update([...criteriosQueSuman(2000), 'estado_entrevista' => 'desaprobada']));
    fijarDesempateComo($this->vocal, $this->convocatoria, $datos)->assertSessionHasNoErrors();
    publicarLosFinales($this->convocatoria, $this->rrhh);

    fijarDesempateComo($this->vocal, $this->convocatoria, ['puesto_id' => $this->puesto->id, 'orden' => [$this->otro->id, $this->uno->id], 'justificacion' => 'Otra.'])
        ->assertSessionHasErrors('plazo');

    expect(evaluacionDeDesempate($this->otro)->prioridad_desempate)->toBe(2);
});

test('si dos quedan con el mismo final pero distinta entrevista, la calculadora los ordena y no hay empate que resolver', function () {
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($this->convocatoria->id)->update(['bonificacion_discapacidad' => true]));
    $conBonificacion = postulacionEnviadaEn($this->otroPuesto);
    $sinBonificacion = postulacionEnviadaEn($this->otroPuesto);
    evaluarConEntrevista($sinBonificacion, 4000);
    evaluarConEntrevista($conBonificacion, 3043, ['discapacidad_aceptada' => true]);

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria));
    $filas = $props['puestos'][1]['resultados'];

    expect(array_column($filas, 'final'))->toBe([8800, 8800])
        ->and(array_column($filas, 'codigo'))->toBe([$sinBonificacion->codigoVisible(), $conBonificacion->codigoVisible()])
        ->and(array_column($filas, 'empatado'))->toBe([false, false])
        ->and(collect($props['empates'])->where('puesto_id', $this->otroPuesto->id)->all())->toBe([]);
});
