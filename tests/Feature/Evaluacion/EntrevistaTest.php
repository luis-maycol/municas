<?php

use App\Enums\EstadoEntrevista;
use App\Enums\EtapaDeResultados;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Testing\TestResponse;

// Entrevista de los aptos (FR-002, FR-010 a FR-013, FR-033, FR-038): entrevista con máximo 50 y
// mínimo 30, así que cada criterio vale 12,50. La ventana se fija respecto de la hora de la BD,
// nunca con travelTo() (Principio II).

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1, 1], requisitos: 2);
    [$this->puesto, $this->otroPuesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->vocal = miembroDelPanel($this->convocatoria);
    $this->apto = postulacionEnviadaEn($this->puesto, ['nombres' => 'María Quispe Huamán']);
    evaluarPostulacionComo($this->apto, 'apta');
    abrirLaEntrevista($this->convocatoria);
});

/**
 * Lleva el cronograma hasta la entrevista, abre su ventana y publica la curricular con su plazo de reclamos ya vencido.
 */
function abrirLaEntrevista($convocatoria): void
{
    $ahora = horaDeLaBd();

    moverCronograma($convocatoria, [
        'postulacion_cierre_en' => $ahora->subDays(10),
        'curricular_inicio_en' => $ahora->subDays(9),
        'curricular_fin_en' => $ahora->subDays(8),
        'resultados_curriculares_en' => $ahora->subDays(7),
        'reclamos_inicio_en' => $ahora->subDays(7),
        'reclamos_fin_en' => $ahora->subDays(6),
        'absolucion_inicio_en' => $ahora->subDays(6),
        'absolucion_fin_en' => $ahora->subDays(5),
        'entrevista_inicio_en' => $ahora->subHour(),
        'entrevista_fin_en' => $ahora->addHours(2),
    ]);
    enContextoGlobal(fn () => Publicacion::factory()->de($convocatoria)->conPlazo($ahora->subDay(), $ahora->subHour())->create(['etapa' => EtapaDeResultados::Curricular]));
}

/**
 * @param  array<string, mixed>  $datos
 */
function guardarEntrevistaComo(User $usuario, $convocatoria, Postulacion $postulacion, array $datos): TestResponse
{
    $url = rutaDeEvaluacion('entrevista.update', $convocatoria, [$postulacion->id]);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->put($url, $datos);
}

/**
 * @param  list<string|int|float>  $valores  experiencia, conocimiento, cultura y razonamiento
 * @return array<string, mixed>
 */
function datosDeEntrevista(Postulacion $postulacion, array $valores, ?int $version = null): array
{
    return [
        'version' => $version ?? entrevistaDe($postulacion)->version,
        'criterios' => array_combine(['experiencia', 'conocimiento', 'cultura', 'razonamiento'], $valores),
    ];
}

function entrevistaDe(Postulacion $postulacion): Evaluacion
{
    return consultarSinAislamiento(fn (): Evaluacion => Evaluacion::query()->where('postulacion_id', $postulacion->id)->firstOrFail());
}

test('la lista trae solo las aptas con sus criterios, máximos, suma, estado y versión', function () {
    $noApta = postulacionEnviadaEn($this->puesto);
    evaluarPostulacionComo($noApta, 'noApta');
    $conEntrevista = postulacionEnviadaEn($this->otroPuesto);
    enContextoGlobal(fn () => Evaluacion::factory()->de($conEntrevista)->apta()->create([
        'entrevista_experiencia' => 1000, 'entrevista_conocimiento' => 800, 'entrevista_cultura' => 700, 'entrevista_razonamiento' => 600,
        'estado_entrevista' => EstadoEntrevista::Aprobada,
    ]));

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'entrevista.index', $this->convocatoria));
    $aptos = collect($props['puestos'])->flatMap(fn (array $puesto): array => $puesto['aptos']);

    expect($props['maximos'])->toBe(['experiencia' => 1250, 'conocimiento' => 1250, 'cultura' => 1250, 'razonamiento' => 1250])
        ->and($props['minimo'])->toBe(3000)
        ->and($props['bloqueo'])->toBeNull()
        ->and($props['puede_evaluar'])->toBeTrue()
        ->and($props['avance'])->toBe(['registradas' => 1, 'total' => 2])
        ->and($aptos->pluck('codigo')->all())->toContain($this->apto->codigoVisible(), $conEntrevista->codigoVisible())
        ->and($aptos->pluck('codigo')->all())->not->toContain($noApta->codigoVisible());

    $registrada = $aptos->firstWhere('codigo', $conEntrevista->codigoVisible());
    $pendiente = $aptos->firstWhere('codigo', $this->apto->codigoVisible());

    expect($registrada['suma'])->toBe(3100)
        ->and($registrada['estado_entrevista'])->toBe('aprobada')
        ->and($registrada['criterios']['cultura'])->toBe(700)
        ->and($pendiente['estado_entrevista'])->toBe('pendiente')
        ->and($pendiente['suma'])->toBeNull()
        ->and($pendiente['version'])->toBe(1);
});

test('10, 8, 7 y 6 suman 31 y aprueban; 5, 5, 5 y 5 suman 20 y desaprueban', function () {
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, ['10', '8', '7', '6']))
        ->assertSessionHasNoErrors();

    $evaluacion = entrevistaDe($this->apto);

    expect($evaluacion->estado_entrevista)->toBe(EstadoEntrevista::Aprobada)
        ->and([$evaluacion->entrevista_experiencia, $evaluacion->entrevista_conocimiento, $evaluacion->entrevista_cultura, $evaluacion->entrevista_razonamiento])->toBe([1000, 800, 700, 600])
        ->and($evaluacion->version)->toBe(2);

    $otra = postulacionEnviadaEn($this->puesto);
    evaluarPostulacionComo($otra, 'apta');
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $otra, datosDeEntrevista($otra, [5, 5, 5, 5]))->assertSessionHasNoErrors();

    expect(entrevistaDe($otra)->estado_entrevista)->toBe(EstadoEntrevista::Desaprobada);
});

test('el mínimo exacto aprueba y una centésima menos desaprueba; acepta coma decimal', function () {
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, ['12,50', '12.5', '5', '0']))
        ->assertSessionHasNoErrors();

    expect(entrevistaDe($this->apto)->estado_entrevista)->toBe(EstadoEntrevista::Aprobada);

    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, ['12,50', '12.5', '4,99', '0']))
        ->assertSessionHasNoErrors();

    expect(entrevistaDe($this->apto)->estado_entrevista)->toBe(EstadoEntrevista::Desaprobada);
});

test('un puntaje negativo, con tres decimales o mayor que el máximo da 422 en su criterio y no guarda', function (string|int $valor) {
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [10, $valor, 5, 5]))
        ->assertSessionHasErrors('criterios.conocimiento');

    expect(entrevistaDe($this->apto)->estado_entrevista)->toBe(EstadoEntrevista::Pendiente)
        ->and(entrevistaDe($this->apto)->version)->toBe(1);
})->with(['negativo' => ['-1'], 'tres decimales' => ['5,555'], 'sobre el máximo' => ['13'], 'texto' => ['abc']]);

test('«No se presentó» deja la entrevista sin puntajes', function () {
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, ['version' => 1, 'no_se_presento' => true])
        ->assertSessionHasNoErrors();

    $evaluacion = entrevistaDe($this->apto);

    expect($evaluacion->estado_entrevista)->toBe(EstadoEntrevista::NoSePresento)
        ->and($evaluacion->entrevista_experiencia)->toBeNull()
        ->and($evaluacion->entrevista_razonamiento)->toBeNull();
});

test('un no apto da 404 y no se le crea entrevista', function () {
    $noApta = postulacionEnviadaEn($this->puesto);
    evaluarPostulacionComo($noApta, 'noApta');
    $sinEvaluar = postulacionEnviadaEn($this->puesto);

    guardarEntrevistaComo($this->vocal, $this->convocatoria, $noApta, ['version' => 1, 'criterios' => ['experiencia' => 1, 'conocimiento' => 1, 'cultura' => 1, 'razonamiento' => 1]])->assertNotFound();
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $sinEvaluar, ['version' => 1, 'no_se_presento' => true])->assertNotFound();

    expect(entrevistaDe($noApta)->estado_entrevista)->toBe(EstadoEntrevista::Pendiente);
});

test('fuera de la ventana de la entrevista da 422 en plazo, antes y después', function () {
    $ahora = horaDeLaBd();

    moverCronograma($this->convocatoria, ['entrevista_inicio_en' => $ahora->addHour(), 'entrevista_fin_en' => $ahora->addHours(3)]);
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [1, 1, 1, 1]))->assertSessionHasErrors('plazo');

    moverCronograma($this->convocatoria, ['entrevista_inicio_en' => $ahora->subHours(3), 'entrevista_fin_en' => $ahora->subHour()]);
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [1, 1, 1, 1]))->assertSessionHasErrors('plazo');

    expect(entrevistaDe($this->apto)->estado_entrevista)->toBe(EstadoEntrevista::Pendiente);
});

test('sin los resultados curriculares publicados da 422 en bloqueo', function () {
    enContextoGlobal(fn () => Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->delete());

    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [1, 1, 1, 1]))
        ->assertSessionHasErrors(['bloqueo' => 'Primero se publican los resultados de la evaluación curricular.']);

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'entrevista.index', $this->convocatoria));

    expect($props['bloqueo'])->toBe('Primero se publican los resultados de la evaluación curricular.')
        ->and($props['puede_evaluar'])->toBeFalse();
});

test('con el plazo de reclamos de la curricular abierto da 422 en bloqueo', function () {
    $ahora = horaDeLaBd();
    enContextoGlobal(fn () => Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->update(['reclamos_fin_en' => $ahora->addHour()->format('Y-m-d H:i:s.u')]));

    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [1, 1, 1, 1]))
        ->assertSessionHasErrors('bloqueo');

    expect(entrevistaDe($this->apto)->estado_entrevista)->toBe(EstadoEntrevista::Pendiente);
});

test('con reclamos presentados da 422 en bloqueo con cuántos faltan', function () {
    enContextoGlobal(function () {
        $publicacion = Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->firstOrFail();
        Reclamo::factory()->deConvocatoria($this->convocatoria)->count(2)->create(['publicacion_id' => $publicacion->id]);
    });

    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [1, 1, 1, 1]))
        ->assertSessionHasErrors(['bloqueo' => 'Hay 2 reclamos sin resolver de la evaluación curricular.']);
});

test('una versión cambiada da 422 en version y no guarda', function () {
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [10, 8, 7, 6], 7))
        ->assertSessionHasErrors('version');

    expect(entrevistaDe($this->apto)->estado_entrevista)->toBe(EstadoEntrevista::Pendiente);
});

test('un evaluador fuera del comité recibe 403 y uno de otra municipalidad, 404', function () {
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad)->conDobleFactor());
    $otra = Municipalidad::factory()->create();
    $rrhhDeOtra = crearUsuarioGlobal(User::factory()->rrhh($otra)->conDobleFactor());
    $datos = datosDeEntrevista($this->apto, [10, 8, 7, 6]);

    guardarEntrevistaComo($ajeno, $this->convocatoria, $this->apto, $datos)->assertForbidden();

    $url = rutaDeEvaluacion('entrevista.update', $this->convocatoria, [$this->apto->id]);
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($rrhhDeOtra)->put($url, $datos)->assertNotFound();

    expect(entrevistaDe($this->apto)->estado_entrevista)->toBe(EstadoEntrevista::Pendiente);
});

test('cada puntaje que cambia se audita con el código, el criterio y los valores anterior y nuevo', function () {
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [10, 8, 7, 6]))->assertSessionHasNoErrors();
    guardarEntrevistaComo($this->vocal, $this->convocatoria, $this->apto, datosDeEntrevista($this->apto, [10, 9, 7, 6]))->assertSessionHasNoErrors();

    $auditorias = auditoriasDe('evaluacion.entrevista_registrada');
    $ultima = end($auditorias);

    expect($auditorias)->toHaveCount(5)
        ->and($ultima->actor_id)->toBe($this->vocal->id)
        ->and($ultima->detalle['codigo'])->toBe($this->apto->codigo)
        ->and($ultima->detalle['criterio'])->toBe('conocimiento')
        ->and($ultima->detalle['antes'])->toBe(800)
        ->and($ultima->detalle['despues'])->toBe(900);
});
