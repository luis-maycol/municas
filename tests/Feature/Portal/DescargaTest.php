<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\TipoDocumento;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T336: DocumentoPublicoController y la ruta portal.documentos.show (FR-016,
// R-68).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Descarga pública de `$documento` bajo `$slug` y `$convocatoria`, sin tenant ni sesión.
 */
function descargaPublica(string $slug, Convocatoria $convocatoria, DocumentoConvocatoria $documento): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->get(route('portal.documentos.show', [$slug, $convocatoria->id, $documento->id]));
}

test('las bases verificadas se descargan con una redirección a la URL temporal que no se guarda en caché', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $bases = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::query()->where('convocatoria_id', $convocatoria->id)->firstOrFail());

    $respuesta = descargaPublica($municipalidad->slug, $convocatoria, $bases);

    $respuesta->assertStatus(302);
    expect($respuesta->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $respuesta->headers->get('Location'))->not->toBe('')
        ->and((string) $respuesta->headers->get('Location'))->not->toContain(route('portal.documentos.show', [$municipalidad->slug, $convocatoria->id, $bases->id]));
});

test('un formato y el adjunto de un comunicado también se descargan', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $formato = documentoVerificado($convocatoria, TipoDocumento::FormatoDeclaracion, ['nombre' => 'Formato']);
    $adjunto = documentoVerificado($convocatoria, TipoDocumento::AdjuntoComunicado, ['nombre' => 'Anexo']);
    enContextoGlobal(fn () => Comunicado::factory()->de($convocatoria)->create(['documento_id' => $adjunto->id]));

    descargaPublica($municipalidad->slug, $convocatoria, $formato)->assertStatus(302);
    descargaPublica($municipalidad->slug, $convocatoria, $adjunto)->assertStatus(302);
});

test('responde 404 si el documento no se puede descargar en el portal', function (Closure $caso) {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();

    [$slug, $convocatoria, $documento] = $caso($municipalidad, $otra);

    descargaPublica($slug, $convocatoria, $documento)->assertNotFound();
})->with([
    'de un borrador' => [function (Municipalidad $municipalidad): array {
        $borrador = borradorCompleto($municipalidad);
        $bases = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::query()->where('convocatoria_id', $borrador->id)->firstOrFail());

        return [$municipalidad->slug, $borrador, $bases];
    }],
    'de otra convocatoria' => [function (Municipalidad $municipalidad): array {
        $una = publicadaCompleta($municipalidad);
        $otra = publicadaCompleta($municipalidad);
        $basesDeLaOtra = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::query()->where('convocatoria_id', $otra->id)->firstOrFail());

        return [$municipalidad->slug, $una, $basesDeLaOtra];
    }],
    'bajo el slug de otra municipalidad' => [function (Municipalidad $municipalidad, Municipalidad $otra): array {
        $convocatoria = publicadaCompleta($municipalidad);
        $bases = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::query()->where('convocatoria_id', $convocatoria->id)->firstOrFail());

        return [$otra->slug, $convocatoria, $bases];
    }],
    'no verificado' => [function (Municipalidad $municipalidad): array {
        $convocatoria = publicadaCompleta($municipalidad);
        $pendiente = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::factory()->de($convocatoria)->create(['tipo' => TipoDocumento::FormatoDeclaracion]));

        return [$municipalidad->slug, $convocatoria, $pendiente];
    }],
    'reemplazado' => [function (Municipalidad $municipalidad): array {
        $convocatoria = publicadaCompleta($municipalidad);
        $anterior = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::factory()->de($convocatoria)->verificado()->create([
            'nombre' => 'Bases anteriores',
            'reemplazado_en' => horaDeLaBd(),
        ]));

        return [$municipalidad->slug, $convocatoria, $anterior];
    }],
    'un sustento que ningún comunicado publica' => [function (Municipalidad $municipalidad): array {
        $convocatoria = publicadaCompleta($municipalidad);
        $sustento = documentoVerificado($convocatoria, TipoDocumento::SustentoCancelacion, ['nombre' => 'Sustento']);

        return [$municipalidad->slug, $convocatoria, $sustento];
    }],
]);

test('el 404 de un documento ajeno es idéntico al de uno inexistente', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada);
    $ajena = publicadaCompleta(Municipalidad::factory()->create());
    $basesAjenas = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::query()->where('convocatoria_id', $ajena->id)->firstOrFail());
    app(MunicipalidadActual::class)->limpiar();

    $ajeno = $this->get(route('portal.documentos.show', [$municipalidad->slug, $convocatoria->id, $basesAjenas->id]));
    $inexistente = $this->get(route('portal.documentos.show', [$municipalidad->slug, $convocatoria->id, $basesAjenas->id + 1000]));

    expect($ajeno->status())->toBe(404)
        ->and($inexistente->status())->toBe(404)
        ->and($ajeno->viewData('page')['props'])->toEqual($inexistente->viewData('page')['props'])
        ->and($ajeno->viewData('page')['component'])->toBe($inexistente->viewData('page')['component']);
});
