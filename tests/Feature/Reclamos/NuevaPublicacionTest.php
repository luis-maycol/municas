<?php

use App\Enums\CargoComite;
use App\Enums\EstadoCurricular;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use Illuminate\Support\Facades\Storage;

// Nueva publicación tras reclamos fundados (FR-032, R-106): número siguiente, la anterior se
// conserva, y solo pueden reclamar quienes cambiaron respecto de la vigente.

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
});

/**
 * Corrige la marca de la postulación no apta con un reclamo fundado y deja la curricular fuera de su ventana.
 */
function corregirLaNoApta(): void
{
    $test = test();
    $ahora = horaDeLaBd();
    moverCronograma($test->convocatoria, ['curricular_inicio_en' => $ahora->subHours(3), 'curricular_fin_en' => $ahora->subHour()]);
    $reclamo = crearReclamoDe($test->noApto, $test->publicacion, estado: 'fundado');
    $evaluacion = consultarSinAislamiento(fn (): Evaluacion => Evaluacion::query()->where('postulacion_id', $test->postulacionNoApta->id)->firstOrFail());

    guardarCurricularComo($test->vocal, $test->convocatoria, $test->postulacionNoApta, [
        'version' => $evaluacion->version,
        'marcas' => marcasDelPuesto($test->puesto),
        'reclamo_id' => $reclamo->id,
    ])->assertSessionHasNoErrors();
}

/**
 * Genera el acta siguiente de la curricular y le sube el escaneo verificado.
 */
function actaRectificada(): Acta
{
    generarActaComo(test()->rrhh, test()->convocatoria)->assertSessionHasNoErrors();
    $acta = ultimaActaDe(test()->convocatoria);
    conEscaneoVerificado($acta);

    return $acta;
}

test('tras una corrección el acta es la número 2 y exige su escaneo antes de volver a publicar', function () {
    corregirLaNoApta();
    generarActaComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();
    $acta = ultimaActaDe($this->convocatoria);

    expect($acta->numero)->toBe(2);

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, ...plazoDeFinales()])->assertSessionHasErrors('acta');
    expect(session('errors')->first('acta'))->toContain('Falta el acta firmada');
});

test('volver a publicar conserva la publicación 1, lleva el número 2 y deja reclamar solo a quien cambió', function () {
    corregirLaNoApta();
    $acta = actaRectificada();
    $plazo = plazoDeFinales();

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, ...$plazo])->assertSessionHasNoErrors();

    $publicaciones = consultarSinAislamiento(fn () => Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->orderBy('numero')->get());
    [$primera, $segunda] = $publicaciones->all();
    $codigo = fn ($postulante): string => consultarSinAislamiento(fn (): string => Postulacion::query()->where('postulante_id', $postulante->id)->value('codigo'));
    $filas = consultarSinAislamiento(fn () => ResultadoPublicado::query()->where('publicacion_id', $segunda->id)->get()->keyBy('codigo'));

    expect($publicaciones)->toHaveCount(2)
        ->and($primera->numero)->toBe(1)
        ->and($segunda->numero)->toBe(2)
        ->and($segunda->acta_id)->toBe($acta->id)
        ->and($filas[$codigo($this->noApto)]->resultado)->toBe('apta')
        ->and($filas[$codigo($this->noApto)]->puede_reclamar)->toBeTrue()
        ->and($filas[$codigo($this->apto)]->puede_reclamar)->toBeFalse()
        ->and(consultarSinAislamiento(fn (): int => ResultadoPublicado::query()->where('publicacion_id', $primera->id)->count()))->toBe(2);

    $etapa = propsDeInertia(test()->actingAs($this->noApto->user)->get(rutaDePostulacion('resultados.show', $this->convocatoria)))['etapas'][0];

    expect($etapa['publicacion']['numero'])->toBe(2)
        ->and($etapa['publicacion']['actualizada'])->toBeTrue()
        ->and($etapa['puede_reclamar'])->toBeTrue()
        ->and($etapa['resultado'])->toBe(EstadoCurricular::Apta->value);
});

test('la página pública dice «Actualizado el …» tras la nueva publicación', function () {
    corregirLaNoApta();
    $acta = actaRectificada();
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, ...plazoDeFinales()])->assertSessionHasNoErrors();

    $props = propsDelPortal(route('portal.resultados.show', [$this->municipalidad->slug, $this->convocatoria->id]));

    expect($props['etapas'][0]['numero'])->toBe(2)
        ->and($props['etapas'][0]['actualizada_en'])->toBeString();
});

test('el plazo nuevo lo fija RRHH con las reglas de siempre: es obligatorio si alguien cambió y debe empezar después de ahora', function () {
    corregirLaNoApta();
    $acta = actaRectificada();

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id])->assertSessionHasErrors('reclamos_inicio');
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, ...plazoDeFinales(-2)])->assertSessionHasErrors('reclamos_inicio');

    $plazo = plazoDeFinales();
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, 'reclamos_inicio' => $plazo['reclamos_fin'], 'reclamos_fin' => $plazo['reclamos_inicio']])->assertSessionHasErrors('reclamos_fin');

    expect(consultarSinAislamiento(fn (): int => Publicacion::query()->count()))->toBe(1);
});

test('si nadie cambió el plazo no es obligatorio y nadie puede reclamar', function () {
    corregirLaNoApta();
    $acta = actaRectificada();
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, ...plazoDeFinales()])->assertSessionHasNoErrors();

    // Otro miembro vigente del comité cambia el acta (el bloque de firmas) sin cambiar ningún resultado.
    miembroDelPanel($this->convocatoria, Rol::Evaluador, CargoComite::Secretario);
    $acta3 = actaRectificada();
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta3->id])->assertSessionHasNoErrors();

    $tercera = consultarSinAislamiento(fn (): Publicacion => Publicacion::query()->where('convocatoria_id', $this->convocatoria->id)->where('numero', 3)->firstOrFail());

    expect($tercera->reclamos_inicio_en)->toBeNull()
        ->and($tercera->reclamos_fin_en)->toBeNull()
        ->and(consultarSinAislamiento(fn (): int => ResultadoPublicado::query()->where('publicacion_id', $tercera->id)->where('puede_reclamar', true)->count()))->toBe(0);
});

test('con reclamos presentados de la publicación anterior no se vuelve a publicar, y los reclamos de la anterior no se reenvían', function () {
    $ahora = horaDeLaBd();
    fijarPlazoDeReclamos($this->publicacion, $ahora->subHour(), $ahora->addHour());
    presentarReclamoComo($this->apto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();
    corregirLaNoApta();
    $acta = actaRectificada();

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, ...plazoDeFinales()])->assertSessionHasErrors('etapa');
    expect(session('errors')->first('etapa'))->toBe('Hay 1 reclamo sin resolver de la evaluación curricular: resuélvelo antes de publicar de nuevo.');

    $reclamo = reclamoDe($this->publicacion, $this->apto);
    resolverReclamoComo($this->vocal, $this->convocatoria, $reclamo, ['estado' => 'infundado', 'respuesta' => 'Se mantiene.'])->assertSessionHasNoErrors();
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $acta->id, ...plazoDeFinales()])->assertSessionHasNoErrors();

    // La publicación 1 ya no es la vigente: reenviar solo devuelve el reclamo que ya existía y no crea otro.
    $antes = consultarSinAislamiento(fn (): int => Reclamo::query()->count());
    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion, ['texto' => 'Otro intento.']);

    expect(consultarSinAislamiento(fn (): int => Reclamo::query()->count()))->toBe($antes)
        ->and(reclamoDe($this->publicacion, $this->noApto)->texto)->not->toBe('Otro intento.');
});
