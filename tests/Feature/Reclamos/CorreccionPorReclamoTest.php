<?php

use App\Enums\CargoComite;
use App\Enums\EstadoCurricular;
use App\Enums\EstadoEntrevista;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Corrección por reclamo fundado (FR-031, SC-010, R-109): el reclamo habilita corregir SU
// postulación en SU etapa fuera de la ventana, hasta la siguiente publicación de esa etapa.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->puesto = puestosDeLaConvocatoria($this->convocatoria)[0];
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    [$acta, $this->apto, $this->noApto] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    $this->publicacion = publicarCurricular($this->convocatoria, $this->rrhh, $acta);
    $this->postulacionNoApta = consultarSinAislamiento(fn (): Postulacion => Postulacion::query()->where('postulante_id', $this->noApto->id)->firstOrFail());
    $this->postulacionApta = consultarSinAislamiento(fn (): Postulacion => Postulacion::query()->where('postulante_id', $this->apto->id)->firstOrFail());

    // La ventana de la evaluación curricular ya terminó: sin reclamo no se puede corregir.
    $ahora = horaDeLaBd();
    moverCronograma($this->convocatoria, ['curricular_inicio_en' => $ahora->subHours(3), 'curricular_fin_en' => $ahora->subHour()]);
});

/**
 * Evaluación de la postulación, leída sin aislamiento.
 */
function evaluacionDeReclamo(Postulacion $postulacion): Evaluacion
{
    return consultarSinAislamiento(fn (): Evaluacion => Evaluacion::query()->where('postulacion_id', $postulacion->id)->firstOrFail());
}

/**
 * Pide dejar todos los requisitos de la postulación como «cumple», con el reclamo indicado.
 */
function corregirComo($usuario, $convocatoria, Postulacion $postulacion, ?int $reclamoId): TestResponse
{
    return guardarCurricularComo($usuario, $convocatoria, $postulacion, [
        'version' => evaluacionDeReclamo($postulacion)->version,
        'marcas' => marcasDelPuesto(consultarSinAislamiento(fn () => $postulacion->puestoVigente), []),
        'reclamo_id' => $reclamoId,
    ]);
}

test('sin reclamo la corrección fuera de la ventana da 422, y con un reclamo fundado se corrige y pasa a «Apto»', function () {
    corregirComo($this->vocal, $this->convocatoria, $this->postulacionNoApta, null)->assertSessionHasErrors('plazo');
    expect(evaluacionDeReclamo($this->postulacionNoApta)->estado_curricular)->toBe(EstadoCurricular::NoApta);

    $reclamo = crearReclamoDe($this->noApto, $this->publicacion, estado: 'fundado');
    corregirComo($this->vocal, $this->convocatoria, $this->postulacionNoApta, $reclamo->id)->assertSessionHasNoErrors();

    expect(evaluacionDeReclamo($this->postulacionNoApta)->estado_curricular)->toBe(EstadoCurricular::Apta);
});

test('la auditoría trae el valor anterior, el nuevo y el número de reclamo', function () {
    $reclamo = crearReclamoDe($this->noApto, $this->publicacion, estado: 'fundado');
    corregirComo($this->vocal, $this->convocatoria, $this->postulacionNoApta, $reclamo->id)->assertSessionHasNoErrors();

    $auditoria = collect(auditoriasDe('evaluacion.marca_registrada'))->first(fn ($fila): bool => ($fila->detalle['reclamo_id'] ?? null) === $reclamo->id);

    expect($auditoria)->not->toBeNull()
        ->and($auditoria->detalle['antes']['cumple'])->toBeFalse()
        ->and($auditoria->detalle['despues']['cumple'])->toBeTrue();
});

test('el reclamo no sirve para otra postulación, ni infundado o presentado, ni tras una publicación posterior', function () {
    $fundado = crearReclamoDe($this->noApto, $this->publicacion, estado: 'fundado');
    $infundado = crearReclamoDe($this->apto, $this->publicacion, estado: 'infundado');

    // El reclamo de otra persona no corrige esta postulación.
    corregirComo($this->vocal, $this->convocatoria, $this->postulacionApta, $fundado->id)->assertSessionHasErrors('reclamo_id');
    corregirComo($this->vocal, $this->convocatoria, $this->postulacionApta, $infundado->id)->assertSessionHasErrors('reclamo_id');

    $presentado = enContextoGlobal(fn () => Reclamo::factory()->deConvocatoria($this->convocatoria)->create([
        'publicacion_id' => Publicacion::factory()->de($this->convocatoria)->conPlazo(horaDeLaBd()->subHour(), horaDeLaBd()->addHour())->create([
            'numero' => 3,
            'acta_id' => Acta::factory()->de($this->convocatoria)->create(['numero' => 3])->id,
        ])->id,
        'postulacion_id' => $this->postulacionNoApta->id,
    ]));
    corregirComo($this->vocal, $this->convocatoria, $this->postulacionNoApta, $presentado->id)->assertSessionHasErrors('reclamo_id');

    // Una publicación posterior de la etapa cierra la corrección con el reclamo de la anterior.
    enContextoGlobal(fn () => Publicacion::factory()->de($this->convocatoria)->conPlazo(horaDeLaBd()->addHour(), horaDeLaBd()->addHours(3))->create([
        'numero' => 2,
        'acta_id' => Acta::factory()->de($this->convocatoria)->create(['numero' => 2])->id,
    ]));
    corregirComo($this->vocal, $this->convocatoria, $this->postulacionNoApta, $fundado->id)->assertSessionHasErrors('reclamo_id');

    expect(evaluacionDeReclamo($this->postulacionNoApta)->estado_curricular)->toBe(EstadoCurricular::NoApta);
});

test('un reclamo fundado sobre los finales permite corregir la entrevista y las bonificaciones, pero no las marcas', function () {
    $ahora = horaDeLaBd();
    moverElCronogramaALaEntrevista($this->convocatoria);
    vencerElPlazoDe($this->publicacion);
    moverCronograma($this->convocatoria, ['entrevista_inicio_en' => $ahora->subHours(3), 'entrevista_fin_en' => $ahora->subHour()]);

    $finales = enContextoGlobal(fn () => Publicacion::factory()->de($this->convocatoria)->conPlazo($ahora->subHour(), $ahora->addHour())->create([
        'etapa' => EtapaDeResultados::Finales,
        'acta_id' => Acta::factory()->de($this->convocatoria)->create(['etapa' => EtapaDeResultados::Finales])->id,
    ]));
    $reclamo = crearReclamoDe($this->apto, $finales, estado: 'fundado');
    $entrevista = $this->actingAs($this->vocal);

    $datos = fn (?int $reclamoId): array => [
        'version' => evaluacionDeReclamo($this->postulacionApta)->version,
        'criterios' => ['experiencia' => '12.50', 'conocimiento' => '12.50', 'cultura' => '12.50', 'razonamiento' => '12.50'],
        'reclamo_id' => $reclamoId,
    ];
    $url = rutaDeEvaluacion('entrevista.update', $this->convocatoria, [$this->postulacionApta->id]);

    app(MunicipalidadActual::class)->limpiar();
    $entrevista->put($url, $datos(null))->assertSessionHasErrors('plazo');

    app(MunicipalidadActual::class)->limpiar();
    $entrevista->put($url, $datos($reclamo->id))->assertSessionHasNoErrors();

    expect(evaluacionDeReclamo($this->postulacionApta)->estado_entrevista)->toBe(EstadoEntrevista::Aprobada);

    // Las bonificaciones sí; las marcas de los requisitos, no.
    declararBonificacion($this->postulacionApta, 'discapacidad');
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($this->convocatoria->id)->update(['bonificacion_discapacidad' => true]));

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacionApta, [
        'version' => evaluacionDeReclamo($this->postulacionApta)->version,
        'marcas' => marcasDelPuesto($this->puesto, [0 => ['cumple' => false, 'observacion' => 'Cambio no permitido.']]),
        'reclamo_id' => $reclamo->id,
    ])->assertSessionHasErrors('marcas');

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacionApta, [
        'version' => evaluacionDeReclamo($this->postulacionApta)->version,
        'marcas' => marcasDelPuesto($this->puesto),
        'bonificaciones' => [['tipo' => 'discapacidad', 'aceptada' => true, 'observacion' => null]],
        'reclamo_id' => $reclamo->id,
    ])->assertSessionHasNoErrors();

    expect(evaluacionDeReclamo($this->postulacionApta)->discapacidad_aceptada)->toBeTrue();
});
