<?php

use App\Enums\CargoComite;
use App\Enums\EstadoMunicipalidad;
use App\Enums\Rol;
use App\Enums\TipoDocumento;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\ResultadoPublicado;
use App\Services\CatalogoDeConvocatorias;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

// Publicación de la etapa curricular (FR-024, FR-025, FR-029, SC-005, R-106): la guarda del acta
// vigente con escaneo verificado y el plazo del cronograma, con la hora fijada respecto de la BD.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    [$this->acta, $this->postulaciones] = convocatoriaConActa($this->convocatoria, $this->rrhh);
});

/**
 * Publicaciones de la convocatoria, leídas sin aislamiento.
 *
 * @return list<Publicacion>
 */
function publicacionesDe(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => Publicacion::query()->where('convocatoria_id', $convocatoria->id)->get()->all());
}

/**
 * Resultados congelados de una publicación, por código de postulación.
 *
 * @return Collection<string, ResultadoPublicado>
 */
function resultadosDe(Publicacion $publicacion)
{
    return consultarSinAislamiento(fn () => ResultadoPublicado::query()->where('publicacion_id', $publicacion->id)->get()->keyBy('codigo'));
}

test('sin acta, con el escaneo sin verificar o con otro acta, publicar da 422 en acta y no publica nada', function () {
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular'])->assertSessionHasErrors('acta');
    expect(session('errors')->first('acta'))->toContain('Falta el acta firmada');

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasErrors('acta');
    expect(session('errors')->first('acta'))->toContain('Falta el acta firmada');

    $pendiente = enContextoGlobal(fn () => DocumentoConvocatoria::factory()->de($this->convocatoria)->create(['tipo' => TipoDocumento::ActaFirmada]));
    enContextoGlobal(fn () => Acta::query()->whereKey($this->acta->id)->update(['escaneo_documento_id' => $pendiente->id]));

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasErrors('acta');
    expect(session('errors')->first('acta'))->toContain('Falta el acta firmada')
        ->and(publicacionesDe($this->convocatoria))->toBeEmpty();
});

test('con un cambio de marca después de subir el escaneo, publicar se rechaza porque el acta ya no coincide', function () {
    conEscaneoVerificado($this->acta);
    enContextoGlobal(fn () => MarcaRequisito::query()->limit(1)->update(['cumple' => false, 'observacion' => 'Cambio posterior.']));

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasErrors('acta');

    expect(session('errors')->first('acta'))->toBe('El acta ya no coincide con los resultados: genera una nueva.')
        ->and(publicacionesDe($this->convocatoria))->toBeEmpty();
});

test('con el plazo de reclamos del cronograma ya empezado se rechaza en plazo', function () {
    conEscaneoVerificado($this->acta);
    $ahora = horaDeLaBd();
    moverCronograma($this->convocatoria, [
        'curricular_fin_en' => $ahora->subMinutes(30),
        'resultados_curriculares_en' => $ahora->subMinute(),
        'reclamos_inicio_en' => $ahora->subMinute(),
        'reclamos_fin_en' => $ahora->addHours(12),
    ]);

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasErrors('plazo');

    expect(session('errors')->first('plazo'))->toBe('Primero mueve las fechas de reclamos en el cronograma.')
        ->and(publicacionesDe($this->convocatoria))->toBeEmpty();
});

test('publicar inserta la publicación con la hora de la BD, el plazo del cronograma y una fila congelada por postulación', function () {
    conEscaneoVerificado($this->acta);
    $cronograma = convocatoriaFresca($this->convocatoria);
    $antes = horaDeLaBd();

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasNoErrors();

    $despues = horaDeLaBd();
    [$publicacion] = publicacionesDe($this->convocatoria);
    $filas = resultadosDe($publicacion);
    [$apta, $noApta] = $this->postulaciones;

    expect(publicacionesDe($this->convocatoria))->toHaveCount(1)
        ->and($publicacion->numero)->toBe(1)
        ->and($publicacion->acta_id)->toBe($this->acta->id)
        ->and($publicacion->publicada_por)->toBe($this->rrhh->id)
        ->and($publicacion->publicada_en->between($antes->subSecond(), $despues->addSecond()))->toBeTrue()
        ->and($publicacion->reclamos_inicio_en->equalTo($cronograma->reclamos_inicio_en))->toBeTrue()
        ->and($publicacion->reclamos_fin_en->equalTo($cronograma->reclamos_fin_en))->toBeTrue()
        ->and($filas)->toHaveCount(2)
        ->and($filas[$apta->codigo]->nombres)->toBe('Postulante 1')
        ->and($filas[$apta->codigo]->dni_parcial)->toStartWith('****')
        ->and($filas[$apta->codigo]->resultado)->toBe('apta')
        ->and($filas[$noApta->codigo]->resultado)->toBe('no_apta')
        ->and($filas->every(fn (ResultadoPublicado $fila): bool => $fila->puede_reclamar && $fila->publico === [] && $fila->puesto_id !== null))->toBeTrue()
        ->and($filas->pluck('posicion')->sort()->values()->all())->toBe([1, 2])
        ->and(json_encode($filas[$apta->codigo]->publico))->not->toContain('observacion');

    $detalle = $filas[$noApta->codigo]->detalle;

    expect(collect($detalle['requisitos'])->firstWhere('cumple', false)['observacion'])->toBe('No acredita el requisito.')
        ->and(json_encode($filas->map->only(['nombres', 'dni_parcial', 'resultado', 'publico'])))->not->toContain('No acredita');
});

test('publicar dos veces con la misma acta devuelve la misma publicación; con otra acta se rechaza', function () {
    conEscaneoVerificado($this->acta);

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasNoErrors();
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasNoErrors();

    expect(publicacionesDe($this->convocatoria))->toHaveCount(1)
        ->and(consultarSinAislamiento(fn (): int => ResultadoPublicado::query()->count()))->toBe(2);

    $otra = enContextoGlobal(fn () => Acta::factory()->de($this->convocatoria)->create(['numero' => 2]));
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $otra->id])->assertSessionHasErrors('etapa');
});

test('corregir una marca después de publicar no cambia lo publicado', function () {
    conEscaneoVerificado($this->acta);
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasNoErrors();
    [$publicacion] = publicacionesDe($this->convocatoria);
    $antes = resultadosDe($publicacion)->map(fn (ResultadoPublicado $fila): array => $fila->only(['nombres', 'resultado', 'publico', 'detalle']))->all();

    enContextoGlobal(function (): void {
        Evaluacion::query()->update(['estado_curricular' => 'no_apta']);
        MarcaRequisito::query()->update(['cumple' => false, 'observacion' => 'Corrección posterior.']);
    });

    expect(resultadosDe($publicacion)->map(fn (ResultadoPublicado $fila): array => $fila->only(['nombres', 'resultado', 'publico', 'detalle']))->all())->toBe($antes);
});

test('se audita etapa.publicada con la etapa, el número, el acta y el plazo, y se invalida el catálogo del portal', function () {
    conEscaneoVerificado($this->acta);
    $this->partialMock(CatalogoDeConvocatorias::class, function ($catalogo): void {
        $catalogo->shouldReceive('invalidarConvocatoria')->once();
    });

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasNoErrors();

    [$auditoria] = auditoriasDe('etapa.publicada');
    [$publicacion] = publicacionesDe($this->convocatoria);

    expect($auditoria->detalle)->toMatchArray(['etapa' => 'curricular', 'numero' => 1, 'acta_id' => $this->acta->id])
        ->and($auditoria->detalle['reclamos_fin_en'])->toBe($publicacion->reclamos_fin_en->utc()->format('Y-m-d\TH:i:s.u\Z'))
        ->and($auditoria->actor_id)->toBe($this->rrhh->id);
});

test('solo RRHH publica y con la municipalidad suspendida el personal no publica', function () {
    conEscaneoVerificado($this->acta);
    $postulante = crearPostulante();

    publicarComo($this->vocal, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertForbidden();
    publicarComo($postulante->user, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertForbidden();

    enContextoGlobal(fn () => Municipalidad::query()->whereKey($this->municipalidad->id)->update(['estado' => EstadoMunicipalidad::Suspendida]));
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertForbidden();

    expect(publicacionesDe($this->convocatoria))->toBeEmpty();
});

test('una etapa que todavía no se publica o un acta de otra convocatoria se rechazan', function () {
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'entrevista', 'acta_id' => $this->acta->id])->assertSessionHasErrors('etapa');

    $otra = convocatoriaEnEvaluacion($this->municipalidad);
    $actaAjena = enContextoGlobal(fn () => Acta::factory()->de($otra)->create());
    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $actaAjena->id])->assertSessionHasErrors('acta');

    expect(publicacionesDe($this->convocatoria))->toBeEmpty();
});

test('el panel de RRHH habilita cada paso solo si el anterior está listo y explica por qué no', function () {
    $panel = fn (): array => propsDeInertia(verEvaluacionComo($this->rrhh, 'evaluacion.index', $this->convocatoria))['etapas'][0];

    $conActa = $panel();
    expect($conActa['acta'])->toMatchArray(['numero' => 1, 'vigente' => true, 'pdf_listo' => true, 'escaneo' => null])
        ->and($conActa['puede'])->toBe(['evaluar' => true, 'generar_acta' => true, 'subir_escaneo' => true, 'publicar' => false])
        ->and($conActa['motivos']['publicar'])->toBe('Falta el acta firmada: falta subir el escaneo y esperar su verificación.')
        ->and($conActa['publicacion_vigente'])->toBeNull();

    conEscaneoVerificado($this->acta);
    expect($panel()['puede']['publicar'])->toBeTrue()
        ->and($panel()['acta']['escaneo']['estado'])->toBe('verificado');

    publicarComo($this->rrhh, $this->convocatoria, ['etapa' => 'curricular', 'acta_id' => $this->acta->id])->assertSessionHasNoErrors();
    $publicada = $panel();

    expect($publicada['publicacion_vigente']['numero'])->toBe(1)
        ->and($publicada['puede'])->toBe(['evaluar' => true, 'generar_acta' => false, 'subir_escaneo' => false, 'publicar' => false])
        ->and($publicada['motivos']['publicar'])->toBe('Esta etapa ya se publicó.');

    $comite = propsDeInertia(verEvaluacionComo($this->vocal, 'evaluacion.index', $this->convocatoria))['etapas'][0];
    expect($comite['puede']['generar_acta'])->toBeFalse()
        ->and($comite['motivos']['generar_acta'])->toBe('Solo RRHH genera el acta.');
});
