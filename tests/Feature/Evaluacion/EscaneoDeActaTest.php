<?php

use App\Enums\CargoComite;
use App\Enums\EstadoDocumento;
use App\Enums\Rol;
use App\Enums\TipoDocumento;
use App\Jobs\VerificarDocumento;
use App\Models\Acta;
use App\Models\DocumentoConvocatoria;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\AlmacenDeDocumentos;
use App\Services\CatalogoDeConvocatorias;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Escaneo firmado del acta (FR-021, FR-023, R-105): la subida directa y la verificación de la 004
// con el máximo de 20 MB y la auditoría propia.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    [$this->acta, $this->postulaciones] = convocatoriaConActa($this->convocatoria, $this->rrhh);
});

/**
 * Pide la URL de subida del escaneo del acta (JSON, como la página).
 *
 * @param  array<string, mixed>  $datos
 */
function iniciarEscaneo(User $usuario, Acta $acta, array $datos = []): TestResponse
{
    $url = rutaDeEvaluacion('actas.escaneo.store', test()->convocatoria, [$acta->id]);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->postJson($url, ['nombre' => 'Acta firmada por el comité', 'tamano_bytes' => 245000, ...$datos]);
}

/**
 * Confirma el escaneo ya «subido» (el objeto se escribe en el disco falso).
 */
function confirmarEscaneo(User $usuario, Acta $acta, int $documentoId, string $contenido = ''): TestResponse
{
    $documento = consultarSinAislamiento(fn (): DocumentoConvocatoria => DocumentoConvocatoria::query()->findOrFail($documentoId));
    Storage::disk('archivos')->put($documento->clave, $contenido === '' ? contenidoDePdf('Acta firmada') : $contenido);
    $url = rutaDeEvaluacion('actas.escaneo.confirmar', test()->convocatoria, [$acta->id, $documentoId]);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->postJson($url);
}

function documentoDeEscaneo(int $id): DocumentoConvocatoria
{
    return consultarSinAislamiento(fn (): DocumentoConvocatoria => DocumentoConvocatoria::query()->findOrFail($id));
}

test('iniciar la subida devuelve una URL prefirmada bajo la carpeta de la municipalidad y la convocatoria', function () {
    $respuesta = iniciarEscaneo($this->rrhh, $this->acta)->assertOk()->assertJsonStructure(['documento' => ['id', 'estado'], 'url', 'headers', 'vence_en']);
    $documento = documentoDeEscaneo($respuesta->json('documento.id'));

    expect($documento->tipo)->toBe(TipoDocumento::ActaFirmada)
        ->and($documento->estado)->toBe(EstadoDocumento::Pendiente)
        ->and($documento->clave)->toMatch("#^tenants/{$this->municipalidad->id}/convocatorias/{$this->convocatoria->id}/[0-9a-f-]{36}\\.pdf$#")
        ->and($respuesta->json('documento.estado'))->toBe('pendiente')
        ->and($respuesta->json('url'))->toContain($documento->clave);
});

test('un tamaño mayor que el máximo del acta o un acta que ya no es vigente dan 422', function () {
    iniciarEscaneo($this->rrhh, $this->acta, ['tamano_bytes' => config('municas.acta_max_bytes') + 1])
        ->assertUnprocessable()->assertJsonValidationErrors('tamano_bytes');

    enContextoGlobal(fn () => MarcaRequisito::query()->limit(1)->update(['cumple' => false, 'observacion' => 'Cambio posterior.']));

    iniciarEscaneo($this->rrhh, $this->acta)->assertUnprocessable()->assertJsonValidationErrors('acta');
    expect(consultarSinAislamiento(fn (): int => DocumentoConvocatoria::query()->where('tipo', TipoDocumento::ActaFirmada)->count()))->toBe(0);
});

test('confirmar liga el documento al acta y lo verifica con su SHA-256, y la auditoría lo registra', function () {
    $documentoId = iniciarEscaneo($this->rrhh, $this->acta)->json('documento.id');
    $contenido = contenidoDePdf('Acta firmada y escaneada');

    confirmarEscaneo($this->rrhh, $this->acta, $documentoId, $contenido)->assertOk()->assertJson(['estado' => 'verificado']);

    $documento = documentoDeEscaneo($documentoId);
    $auditoria = auditoriasDe('acta.escaneo_verificado');

    expect(consultarSinAislamiento(fn (): ?int => Acta::query()->find($this->acta->id)->escaneo_documento_id))->toBe($documentoId)
        ->and($documento->estado)->toBe(EstadoDocumento::Verificado)
        ->and($documento->sha256)->toBe(hash('sha256', $contenido))
        ->and($documento->tamano_bytes)->toBe(strlen($contenido))
        ->and($auditoria)->toHaveCount(1)
        ->and($auditoria[0]->detalle)->toMatchArray(['documento_id' => $documentoId, 'acta_id' => $this->acta->id, 'sha256' => hash('sha256', $contenido)]);
});

test('un escaneo nuevo reemplaza al anterior, que se conserva con su huella', function () {
    $primero = iniciarEscaneo($this->rrhh, $this->acta)->json('documento.id');
    confirmarEscaneo($this->rrhh, $this->acta, $primero)->assertOk();
    $segundo = iniciarEscaneo($this->rrhh, $this->acta, ['nombre' => 'Segundo escaneo'])->json('documento.id');

    confirmarEscaneo($this->rrhh, $this->acta, $segundo, contenidoDePdf('Segundo escaneo'))->assertOk()->assertJson(['estado' => 'verificado']);

    expect(documentoDeEscaneo($primero)->reemplazado_en)->not->toBeNull()
        ->and(documentoDeEscaneo($primero)->sha256)->not->toBeNull()
        ->and(documentoDeEscaneo($segundo)->reemplazado_en)->toBeNull()
        ->and(consultarSinAislamiento(fn (): ?int => Acta::query()->find($this->acta->id)->escaneo_documento_id))->toBe($segundo);
});

test('VerificarDocumento toma 20 MB para el acta y el máximo de los demás documentos para el resto', function () {
    $once = str_repeat('a', 11 * 1048576 - 8);
    $grande = "%PDF-1.7\n{$once}\n%%EOF\n";
    $escaneo = iniciarEscaneo($this->rrhh, $this->acta, ['tamano_bytes' => strlen($grande)])->json('documento.id');
    confirmarEscaneo($this->rrhh, $this->acta, $escaneo, $grande)->assertOk()->assertJson(['estado' => 'verificado']);

    $bases = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::factory()->de($this->convocatoria)->create());
    Storage::disk('archivos')->put($bases->clave, $grande);
    VerificarDocumento::dispatchSync($this->municipalidad->id, $bases->id);

    expect(documentoDeEscaneo($bases->id)->estado)->toBe(EstadoDocumento::Rechazado)
        ->and(documentoDeEscaneo($bases->id)->motivo_rechazo)->toContain('tamaño máximo')
        ->and(documentoDeEscaneo($escaneo)->estado)->toBe(EstadoDocumento::Verificado);
});

test('un .jpg renombrado a PDF se rechaza y el acta no queda con escaneo vigente', function () {
    $documentoId = iniciarEscaneo($this->rrhh, $this->acta)->json('documento.id');

    confirmarEscaneo($this->rrhh, $this->acta, $documentoId, "\xFF\xD8\xFF\xE0 no es un PDF")->assertOk()->assertJson(['estado' => 'rechazado']);

    $documento = documentoDeEscaneo($documentoId);

    expect($documento->estado)->toBe(EstadoDocumento::Rechazado)
        ->and($documento->motivo_rechazo)->toBe('El archivo no es un PDF.')
        ->and($documento->estaVigente())->toBeFalse()
        ->and(Storage::disk('archivos')->exists($documento->clave))->toBeFalse()
        ->and(auditoriasDe('acta.escaneo_verificado'))->toBeEmpty();
});

test('verificar un escaneo no invalida la caché del portal', function () {
    $this->partialMock(CatalogoDeConvocatorias::class, function ($catalogo): void {
        $catalogo->shouldNotReceive('invalidarConvocatoria');
    });
    $documentoId = iniciarEscaneo($this->rrhh, $this->acta)->json('documento.id');

    confirmarEscaneo($this->rrhh, $this->acta, $documentoId)->assertOk()->assertJson(['estado' => 'verificado']);
});

test('el escaneo solo lo ven RRHH y el comité con URL temporal; el portal responde 404 para el acta firmada', function () {
    $documentoId = iniciarEscaneo($this->rrhh, $this->acta)->json('documento.id');
    confirmarEscaneo($this->rrhh, $this->acta, $documentoId)->assertOk();
    $documento = documentoDeEscaneo($documentoId);

    $this->partialMock(AlmacenDeDocumentos::class, function ($almacen) use ($documento): void {
        $almacen->shouldReceive('urlDeDescarga')->twice()
            ->with($documento->clave, "acta-firmada-{$this->convocatoria->codigo}-n1")
            ->andReturn('https://archivos.example.test/escaneo.pdf');
    });

    foreach ([$this->rrhh, $this->vocal] as $usuario) {
        $respuesta = verEvaluacionComo($usuario, 'actas.escaneo.show', $this->convocatoria, [$this->acta->id]);
        $respuesta->assertRedirect('https://archivos.example.test/escaneo.pdf');
        expect((string) $respuesta->headers->get('Cache-Control'))->toContain('no-store');
    }

    app(MunicipalidadActual::class)->limpiar();
    $this->get(route('portal.documentos.show', [$this->municipalidad->slug, $this->convocatoria->id, $documentoId]))->assertNotFound();
});

test('un acta sin escaneo vigente responde 404 en la descarga del escaneo', function () {
    verEvaluacionComo($this->rrhh, 'actas.escaneo.show', $this->convocatoria, [$this->acta->id])->assertNotFound();
});

test('el evaluador y el postulante reciben 403 al subir y al confirmar', function () {
    $postulante = crearPostulante();
    $documentoId = iniciarEscaneo($this->rrhh, $this->acta)->json('documento.id');

    iniciarEscaneo($this->vocal, $this->acta)->assertForbidden();
    iniciarEscaneo($postulante->user, $this->acta)->assertForbidden();
    confirmarEscaneo($this->vocal, $this->acta, $documentoId)->assertForbidden();
    confirmarEscaneo($postulante->user, $this->acta, $documentoId)->assertForbidden();
    expect(consultarSinAislamiento(fn (): ?int => Acta::query()->find($this->acta->id)->escaneo_documento_id))->toBeNull();
});

test('un documento de otra convocatoria o un acta ajena responden 404', function () {
    $otra = convocatoriaEnEvaluacion($this->municipalidad);
    $ajeno = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::factory()->de($otra)->create(['tipo' => TipoDocumento::ActaFirmada]));
    $actaAjena = enContextoGlobal(fn (): Acta => Acta::factory()->de($otra)->create());

    confirmarEscaneo($this->rrhh, $this->acta, $ajeno->id)->assertNotFound();
    iniciarEscaneo($this->rrhh, $actaAjena)->assertNotFound();
});
