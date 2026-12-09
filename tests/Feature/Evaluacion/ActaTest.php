<?php

use App\Enums\CargoComite;
use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Jobs\GenerarActa;
use App\Models\Acta;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Services\AlmacenDeDocumentos;
use App\Services\GeneradorDeActa;
use App\Services\MunicipalidadActual;
use App\Services\ResultadosDeEtapa;
use Illuminate\Support\Facades\Storage;

// Generación del acta (FR-020, FR-022, R-103, R-104): cola `sync` y `Storage::fake('archivos')`.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1, 1]);
    [$this->puesto, $this->otroPuesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
});

/**
 * Cuántos objetos hay en el disco `archivos`.
 */
function objetosDelDisco(): int
{
    return count(Storage::disk('archivos')->allFiles());
}

test('con una postulación sin evaluar, generar el acta da 422 y dice cuántas faltan y de qué puesto', function () {
    evaluarPostulacionComo(postulacionEnviadaEn($this->puesto), 'apta');
    postulacionEnviadaEn($this->otroPuesto);

    $respuesta = generarActaComo($this->rrhh, $this->convocatoria);

    $respuesta->assertSessionHasErrors('etapa');
    expect(session('errors')->first('etapa'))->toBe('Falta 1 postulación del puesto Puesto 2.')
        ->and(ultimaActaDe($this->convocatoria))->toBeNull();
});

test('sin postulaciones enviadas tampoco hay acta', function () {
    generarActaComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('etapa');

    expect(ultimaActaDe($this->convocatoria))->toBeNull();
});

test('con la etapa completa se crea el acta 1 con la hora de la BD y su huella, y el job deja el PDF', function () {
    $antes = horaDeLaBd();
    [$acta] = convocatoriaConActa($this->convocatoria, $this->rrhh);
    $despues = horaDeLaBd();
    $esperada = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): string => app(ResultadosDeEtapa::class)->huella(app(ResultadosDeEtapa::class)->instantanea($this->convocatoria, EtapaDeResultados::Curricular)),
    );

    expect($acta->numero)->toBe(1)
        ->and($acta->generada_por)->toBe($this->rrhh->id)
        ->and($acta->generada_en->between($antes->subSecond(), $despues->addSecond()))->toBeTrue()
        ->and($acta->huella_resultados)->toBe($esperada)
        ->and($acta->pdf_clave)->toStartWith("tenants/{$this->convocatoria->tenant_id}/convocatorias/{$this->convocatoria->id}/")
        ->and($acta->pdf_clave)->toEndWith('.pdf')
        ->and($acta->pdf_bytes)->toBe(Storage::disk('archivos')->size($acta->pdf_clave))
        ->and($acta->pdf_sha256)->toBe(hash('sha256', Storage::disk('archivos')->get($acta->pdf_clave)))
        ->and(Storage::disk('archivos')->get($acta->pdf_clave))->toStartWith('%PDF-')
        ->and(auditoriasDe('acta.generada'))->toHaveCount(1)
        ->and(auditoriasDe('acta.pdf_listo'))->toHaveCount(1);
});

test('pedirla otra vez con los mismos resultados devuelve la misma; cambiar una marca crea la siguiente y conserva la anterior', function () {
    [$primera, $enviadas] = convocatoriaConActa($this->convocatoria, $this->rrhh);

    generarActaComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();

    expect(consultarSinAislamiento(fn (): int => Acta::query()->count()))->toBe(1)
        ->and(ultimaActaDe($this->convocatoria)->id)->toBe($primera->id)
        ->and(objetosDelDisco())->toBe(1);

    enContextoGlobal(fn () => MarcaRequisito::query()->whereKey(
        MarcaRequisito::query()->whereHas('evaluacion', fn ($e) => $e->where('postulacion_id', $enviadas[0]->id))->value('id'),
    )->update(['cumple' => false, 'observacion' => 'Corregido por el comité.']));

    generarActaComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();
    $segunda = ultimaActaDe($this->convocatoria);

    expect($segunda->numero)->toBe(2)
        ->and($segunda->huella_resultados)->not->toBe($primera->huella_resultados)
        ->and(consultarSinAislamiento(fn (): int => Acta::query()->count()))->toBe(2)
        ->and(consultarSinAislamiento(fn (): ?string => Acta::query()->find($primera->id)->pdf_clave))->toBe($primera->pdf_clave)
        ->and(objetosDelDisco())->toBe(2);
});

test('correr el job dos veces no cambia la clave ni deja objetos de más', function () {
    [$acta] = convocatoriaConActa($this->convocatoria, $this->rrhh);

    GenerarActa::dispatchSync($this->municipalidad->id, $acta->id);
    GenerarActa::dispatchSync($this->municipalidad->id, $acta->id);

    expect(consultarSinAislamiento(fn (): ?string => Acta::query()->find($acta->id)->pdf_clave))->toBe($acta->pdf_clave)
        ->and(objetosDelDisco())->toBe(1)
        ->and(auditoriasDe('acta.pdf_listo'))->toHaveCount(1);
});

test('si otro proceso llenó la clave mientras generaba, el job borra su PDF', function () {
    [$acta] = convocatoriaConActa($this->convocatoria, $this->rrhh);
    $ajena = 'tenants/otra/ajena.pdf';
    enContextoGlobal(fn () => Acta::query()->whereKey($acta->id)->update(['pdf_clave' => null, 'pdf_bytes' => null, 'pdf_sha256' => null, 'pdf_generado_en' => null]));
    Storage::disk('archivos')->delete($acta->pdf_clave);

    $this->mock(GeneradorDeActa::class, function ($generador) use ($acta, $ajena): void {
        $generador->shouldReceive('pdf')->once()->andReturnUsing(function () use ($acta, $ajena): string {
            Storage::disk('archivos')->put($ajena, contenidoDePdf());
            // Sin `enContextoGlobal()`: limpiaría el tenant que el job ya tiene fijado.
            app(MunicipalidadActual::class)->sinAislamiento(fn () => Acta::query()->whereKey($acta->id)->update(['pdf_clave' => $ajena, 'pdf_bytes' => 1, 'pdf_sha256' => str_repeat('a', 64), 'pdf_generado_en' => horaDeLaBd()]));

            return contenidoDePdf('Acta del job');
        });
    });

    GenerarActa::dispatchSync($this->municipalidad->id, $acta->id);

    expect(consultarSinAislamiento(fn (): ?string => Acta::query()->find($acta->id)->pdf_clave))->toBe($ajena)
        ->and(Storage::disk('archivos')->allFiles())->toBe([$ajena])
        ->and(auditoriasDe('acta.pdf_listo'))->toHaveCount(1);
});

test('ver el acta redirige a la URL temporal en línea con su nombre y sin caché', function () {
    [$acta] = convocatoriaConActa($this->convocatoria, $this->rrhh);

    $this->partialMock(AlmacenDeDocumentos::class, function ($almacen) use ($acta): void {
        $almacen->shouldReceive('urlDeDescarga')->once()
            ->with($acta->pdf_clave, "acta-curricular-{$this->convocatoria->codigo}-n1")
            ->andReturn('https://archivos.example.test/acta.pdf');
    });

    $respuesta = verEvaluacionComo($this->vocal, 'actas.show', $this->convocatoria, [$acta->id]);

    $respuesta->assertRedirect('https://archivos.example.test/acta.pdf');
    expect((string) $respuesta->headers->get('Cache-Control'))->toContain('no-store');
});

test('sin PDF listo vuelve al panel con «Estamos preparando el acta» y vuelve a despachar el job', function () {
    [$acta] = convocatoriaConActa($this->convocatoria, $this->rrhh);
    enContextoGlobal(fn () => Acta::query()->whereKey($acta->id)->update(['pdf_clave' => null, 'pdf_bytes' => null, 'pdf_sha256' => null, 'pdf_generado_en' => null]));

    verEvaluacionComo($this->rrhh, 'actas.show', $this->convocatoria, [$acta->id])
        ->assertRedirect(rutaDeEvaluacion('evaluacion.index', $this->convocatoria))
        ->assertInertiaFlash('toast.message', 'Estamos preparando el acta. Se puede volver a intentar en unos segundos.');

    expect(consultarSinAislamiento(fn (): ?string => Acta::query()->find($acta->id)->pdf_clave))->not->toBeNull();
});

test('el evaluador y el postulante reciben 403 al generar, y un acta de otra convocatoria da 404', function () {
    evaluarPostulacionComo(postulacionEnviadaEn($this->puesto), 'apta');
    $postulante = crearPostulante();

    generarActaComo($this->vocal, $this->convocatoria)->assertForbidden();
    generarActaComo($postulante->user, $this->convocatoria)->assertForbidden();
    expect(ultimaActaDe($this->convocatoria))->toBeNull();

    $otra = convocatoriaEnEvaluacion($this->municipalidad);
    $actaAjena = enContextoGlobal(fn (): Acta => Acta::factory()->de($otra)->create());

    verEvaluacionComo($this->rrhh, 'actas.show', $this->convocatoria, [$actaAjena->id])->assertNotFound();
});

test('el acta de otra municipalidad responde 404', function () {
    $ajena = Municipalidad::factory()->create();
    $deOtra = convocatoriaEnEvaluacion($ajena);
    $acta = enContextoGlobal(fn (): Acta => Acta::factory()->de($deOtra)->create());

    verEvaluacionComo($this->rrhh, 'actas.show', $this->convocatoria, [$acta->id])->assertNotFound();
});
