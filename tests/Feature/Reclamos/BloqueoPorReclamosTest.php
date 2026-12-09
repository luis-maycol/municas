<?php

use App\Enums\CargoComite;
use App\Enums\EstadoEntrevista;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Bloqueo de la etapa siguiente por reclamos (FR-033, R-109): con un reclamo `presentado` o un plazo
// abierto no se registra la entrevista, no se publican los finales ni se concluye.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1]);
    [$this->puesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    abrirLosFinales($this->convocatoria);
    $this->curricular = consultarSinAislamiento(fn (): Publicacion => Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->where('etapa', EtapaDeResultados::Curricular)->firstOrFail());
    $this->postulacion = postulacionEnviadaEn($this->puesto);
    evaluarPostulacionComo($this->postulacion, 'apta');
});

/**
 * Pide registrar la entrevista (45,00) de la postulación como esa cuenta.
 */
function registrarEntrevistaDeBloqueo(Postulacion $postulacion): TestResponse
{
    $version = consultarSinAislamiento(fn (): int => Evaluacion::query()->where('postulacion_id', $postulacion->id)->value('version'));
    $url = rutaDeEvaluacion('entrevista.update', test()->convocatoria, [$postulacion->id]);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs(test()->vocal)->put($url, [
        'version' => $version,
        'criterios' => ['experiencia' => '11.25', 'conocimiento' => '11.25', 'cultura' => '11.25', 'razonamiento' => '11.25'],
    ]);
}

/**
 * Un reclamo de la postulación sobre la publicación, con la factory.
 *
 * @param  array<string, mixed>  $atributos
 */
function reclamoDeBloqueo(Publicacion $publicacion, Postulacion $postulacion, array $atributos = [], ?string $estado = null): Reclamo
{
    return enContextoGlobal(function () use ($publicacion, $postulacion, $atributos, $estado): Reclamo {
        $factory = Reclamo::factory()->deConvocatoria(test()->convocatoria);

        return ($estado === null ? $factory : $factory->{$estado}())->create(['publicacion_id' => $publicacion->id, 'postulacion_id' => $postulacion->id, ...$atributos]);
    });
}

test('con un reclamo presentado, registrar la entrevista da 422 con cuántos reclamos hay sin resolver', function () {
    reclamoDeBloqueo($this->curricular, $this->postulacion);

    registrarEntrevistaDeBloqueo($this->postulacion)->assertSessionHasErrors(['bloqueo' => 'Hay 1 reclamo sin resolver de la evaluación curricular.']);

    expect(consultarSinAislamiento(fn () => Evaluacion::query()->where('postulacion_id', $this->postulacion->id)->value('estado_entrevista')))->toBe(EstadoEntrevista::Pendiente);
});

test('con el plazo de reclamos de la curricular abierto, tampoco se registra la entrevista', function () {
    $ahora = horaDeLaBd();
    fijarPlazoDeReclamos($this->curricular, $ahora->subHour(), $ahora->addHour());

    registrarEntrevistaDeBloqueo($this->postulacion)->assertSessionHasErrors('bloqueo');

    expect(session('errors')->first('bloqueo'))->toContain('sigue abierto hasta las');
});

test('con un reclamo presentado, publicar los finales da 422 en bloqueo', function () {
    evaluarConEntrevistaSinCrear($this->postulacion);
    reclamoDeBloqueo($this->curricular, $this->postulacion);

    generarActaComo($this->rrhh, $this->convocatoria, ['etapa' => 'finales'])->assertSessionHasNoErrors();
    $acta = ultimaActaDeEtapa($this->convocatoria, 'finales');
    conEscaneoVerificado($acta);
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'finales', 'acta_id' => $acta->id, ...plazoDeFinales()])->assertSessionHasErrors(['bloqueo' => 'Hay 1 reclamo sin resolver de la evaluación curricular.']);

    expect(consultarSinAislamiento(fn (): int => Publicacion::query()->where('etapa', EtapaDeResultados::Finales)->count()))->toBe(0);
});

test('con un reclamo curricular sin resolver, concluir da 422 con el mismo conteo', function () {
    evaluarConEntrevistaSinCrear($this->postulacion);
    $finales = publicarLosFinales($this->convocatoria, $this->rrhh);
    vencerElPlazoDe($finales);
    reclamoDeBloqueo($this->curricular, $this->postulacion);

    $url = rutaDeEvaluacion('conclusion.store', $this->convocatoria);
    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($this->rrhh)->post($url, ['version' => convocatoriaFresca($this->convocatoria)->version])->assertSessionHasErrors('concluir');

    expect(session('errors')->first('concluir'))->toBe('Hay 1 reclamo sin resolver de la evaluación curricular.');
});

test('un reclamo fundado con corrección sin publicar bloquea la etapa siguiente hasta volver a publicar', function () {
    reclamoDeBloqueo($this->curricular, $this->postulacion, estado: 'fundado');

    registrarEntrevistaDeBloqueo($this->postulacion)->assertSessionHasErrors('bloqueo');
    expect(session('errors')->first('bloqueo'))->toContain('correcciones de la evaluación curricular sin publicar');

    // Una nueva publicación de la curricular levanta el bloqueo.
    $ahora = horaDeLaBd();
    enContextoGlobal(fn () => Publicacion::factory()->de($this->convocatoria)->conPlazo($ahora->subDay(), $ahora->subHour())->create([
        'etapa' => EtapaDeResultados::Curricular,
        'numero' => 2,
        'acta_id' => Acta::factory()->de($this->convocatoria)->create(['numero' => 2])->id,
    ]));

    registrarEntrevistaDeBloqueo($this->postulacion)->assertSessionHasNoErrors();
});

test('resueltos los reclamos y con el plazo vencido, se levanta el bloqueo', function () {
    reclamoDeBloqueo($this->curricular, $this->postulacion, estado: 'infundado');

    registrarEntrevistaDeBloqueo($this->postulacion)->assertSessionHasNoErrors();

    expect(consultarSinAislamiento(fn () => Evaluacion::query()->where('postulacion_id', $this->postulacion->id)->value('estado_entrevista')))->toBe(EstadoEntrevista::Aprobada);
});

/**
 * Deja la entrevista de la postulación ya registrada (45,00), sin pasar por la pantalla.
 */
function evaluarConEntrevistaSinCrear(Postulacion $postulacion): void
{
    enContextoGlobal(fn () => Evaluacion::query()->where('postulacion_id', $postulacion->id)->update([
        ...criteriosQueSuman(4500),
        'estado_entrevista' => EstadoEntrevista::Aprobada,
    ]));
}
