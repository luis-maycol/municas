<?php

use App\Enums\EstadoDocumento;
use App\Enums\TipoDocumento;
use App\Jobs\VerificarDocumento;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T316: AlmacenDeDocumentos (T314), la subida con URL prefirmada y el job
// VerificarDocumento (T315) y el comando de limpieza (T316) (US2-7; FR-015, R-67).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Pide la URL de subida como lo hace la página (JSON).
 *
 * @param  array<string, mixed>  $cambios
 */
function iniciarSubida(Municipalidad $municipalidad, Convocatoria $convocatoria, array $cambios = []): TestResponse
{
    return test()->actingAs(rrhhDeConvocatorias($municipalidad))->postJson(
        route('rrhh.documentos.store', [$municipalidad, $convocatoria]),
        ['tipo' => 'bases', 'nombre' => 'Bases de la convocatoria CAS 004-2026', 'tamano_bytes' => 245000, ...$cambios],
    );
}

function documentoFresco(int $id): ?DocumentoConvocatoria
{
    return consultarSinAislamiento(fn (): ?DocumentoConvocatoria => DocumentoConvocatoria::query()->find($id));
}

test('la URL de subida sale para una clave de la carpeta de la municipalidad y la convocatoria', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    $respuesta = iniciarSubida($municipalidad, $convocatoria)->assertOk()->assertJsonStructure(['documento_id', 'url', 'headers', 'vence_en']);

    $documento = documentoFresco($respuesta->json('documento_id'));

    expect($documento->estado)->toBe(EstadoDocumento::Pendiente)
        ->and($documento->tipo)->toBe(TipoDocumento::Bases)
        ->and($documento->tenant_id)->toBe($municipalidad->id)
        ->and($documento->clave)->toMatch("#^tenants/{$municipalidad->id}/convocatorias/{$convocatoria->id}/[0-9a-f-]{36}\\.pdf$#")
        ->and($documento->sha256)->toBeNull()
        ->and($respuesta->json('url'))->toContain($documento->clave);
});

test('se rechaza un tamaño declarado de más de 10 MB, un tipo desconocido y un nombre vacío', function (array $cambios, string $campo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);

    iniciarSubida($municipalidad, $convocatoria, $cambios)->assertUnprocessable()->assertJsonValidationErrors($campo);

    expect(consultarSinAislamiento(fn (): int => DocumentoConvocatoria::query()->count()))->toBe(0);
})->with([
    'más de 10 MB' => [['tamano_bytes' => 10485761], 'tamano_bytes'],
    'tipo desconocido' => [['tipo' => 'contrato'], 'tipo'],
    'nombre vacío' => [['nombre' => ''], 'nombre'],
]);

test('VerificarDocumento acepta un PDF real: guarda tamaño y SHA-256 y lo marca verificado', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $documento = documentoFresco(iniciarSubida($municipalidad, $convocatoria)->json('documento_id'));
    $contenido = contenidoDePdf('Bases verificadas');

    Storage::disk('archivos')->put($documento->clave, $contenido);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.documentos.confirmar', [$municipalidad, $convocatoria, $documento]))
        ->assertSessionHasNoErrors();

    $verificado = documentoFresco($documento->id);

    expect($verificado->estado)->toBe(EstadoDocumento::Verificado)
        ->and($verificado->tamano_bytes)->toBe(strlen($contenido))
        ->and($verificado->sha256)->toBe(hash('sha256', $contenido))
        ->and($verificado->verificado_en)->not->toBeNull()
        ->and(auditoriasDe('documento.verificado'))->toHaveCount(1);
});

test('VerificarDocumento rechaza y borra un archivo que no es PDF, uno de más de 10 MB y uno que no llegó', function (Closure $contenido, string $motivo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $documento = documentoFresco(iniciarSubida($municipalidad, $convocatoria, ['tamano_bytes' => 90])->json('documento_id'));

    // El navegador subió otra cosa que lo declarado, o nada.
    if (($archivo = $contenido()) !== null) {
        Storage::disk('archivos')->put($documento->clave, $archivo);
    }

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.documentos.confirmar', [$municipalidad, $convocatoria, $documento]))
        ->assertSessionHasNoErrors();

    $rechazado = documentoFresco($documento->id);

    expect($rechazado->estado)->toBe(EstadoDocumento::Rechazado)
        ->and($rechazado->motivo_rechazo)->toBe($motivo)
        ->and($rechazado->sha256)->toBeNull()
        ->and(Storage::disk('archivos')->exists($documento->clave))->toBeFalse()
        ->and(auditoriasDe('documento.rechazado'))->toHaveCount(1);
})->with([
    'no es PDF' => [fn (): string => '<html>no soy un PDF</html>', 'El archivo no es un PDF.'],
    'más de 10 MB' => [fn (): string => contenidoDePdf(str_repeat('x', 10485760)), 'El archivo supera el tamaño máximo de 10 MB.'],
    'no llegó' => [fn (): ?string => null, 'El archivo no llegó al almacenamiento. Hay que subirlo otra vez.'],
]);

test('repetir el job no cambia un documento que ya no está pendiente', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $documento = documentoVerificado($convocatoria);
    $resumen = fn (): array => [
        'estado' => documentoFresco($documento->id)->estado,
        'sha256' => documentoFresco($documento->id)->sha256,
        'tamano_bytes' => documentoFresco($documento->id)->tamano_bytes,
        'verificado_en' => documentoFresco($documento->id)->verificado_en?->format('Y-m-d H:i:s.u'),
    ];
    $antes = $resumen();

    Storage::disk('archivos')->put($documento->clave, 'ya no es el mismo archivo');
    VerificarDocumento::dispatch($municipalidad->id, $documento->id);

    expect($resumen())->toBe($antes)
        ->and(auditoriasDe('documento.verificado'))->toBe([]);
});

test('unas bases nuevas verificadas reemplazan a las vigentes, que se conservan', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $anteriores = documentoVerificado($convocatoria);
    $nuevas = documentoFresco(iniciarSubida($municipalidad, $convocatoria)->json('documento_id'));
    Storage::disk('archivos')->put($nuevas->clave, contenidoDePdf('Bases corregidas'));

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.documentos.confirmar', [$municipalidad, $convocatoria, $nuevas]))
        ->assertSessionHasNoErrors();

    expect(documentoFresco($nuevas->id)->estado)->toBe(EstadoDocumento::Verificado)
        ->and(documentoFresco($nuevas->id)->reemplazado_en)->toBeNull()
        ->and(documentoFresco($anteriores->id)->reemplazado_en)->not->toBeNull()
        ->and(Storage::disk('archivos')->exists($anteriores->clave))->toBeTrue();
});

test('el personal ve el documento con una redirección a la URL temporal', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $documento = documentoVerificado($convocatoria);

    $respuesta = $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->get(route('rrhh.documentos.show', [$municipalidad, $convocatoria, $documento]))
        ->assertRedirect();

    expect($respuesta->headers->get('Location'))->toContain($documento->clave);
});

test('quitar un documento de un borrador borra la fila y el objeto', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $documento = documentoVerificado($convocatoria);

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->delete(route('rrhh.documentos.destroy', [$municipalidad, $convocatoria, $documento]))
        ->assertSessionHasNoErrors();

    expect(documentoFresco($documento->id))->toBeNull()
        ->and(Storage::disk('archivos')->exists($documento->clave))->toBeFalse();
});

test('el documento de otra municipalidad da 404', function (string $metodo, string $ruta) {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    $convocatoriaAjena = borradorDe($ajena);
    $documentoAjeno = documentoVerificado($convocatoriaAjena);
    $convocatoriaPropia = borradorDe($propia);

    $this->actingAs(rrhhDeConvocatorias($propia))
        ->{$metodo}(route($ruta, [$propia, $convocatoriaAjena, $documentoAjeno]))
        ->assertNotFound();

    // Tampoco con la convocatoria propia en la ruta.
    $this->actingAs(rrhhDeConvocatorias($propia))
        ->{$metodo}(route($ruta, [$propia, $convocatoriaPropia, $documentoAjeno]))
        ->assertNotFound();

    expect(documentoFresco($documentoAjeno->id)?->estado)->toBe(EstadoDocumento::Verificado);
})->with([
    'ver' => ['get', 'rrhh.documentos.show'],
    'confirmar' => ['post', 'rrhh.documentos.confirmar'],
    'quitar' => ['delete', 'rrhh.documentos.destroy'],
]);

test('municas:limpiar-documentos-pendientes borra los pendientes de más de 24 h con su objeto y es repetible', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = borradorDe($municipalidad);
    $ahora = horaDeLaBd();

    [$viejo, $reciente, $verificadoViejo] = enContextoGlobal(fn (): array => [
        DocumentoConvocatoria::factory()->de($convocatoria)->create(['created_at' => $ahora->subHours(25)]),
        DocumentoConvocatoria::factory()->de($convocatoria)->create(['created_at' => $ahora->subHours(23)]),
        DocumentoConvocatoria::factory()->de($convocatoria)->verificado()->create(['created_at' => $ahora->subHours(48)]),
    ]);

    foreach ([$viejo, $reciente, $verificadoViejo] as $documento) {
        Storage::disk('archivos')->put($documento->clave, contenidoDePdf());
    }

    expect(Artisan::call('municas:limpiar-documentos-pendientes'))->toBe(0)
        ->and(Artisan::call('municas:limpiar-documentos-pendientes'))->toBe(0)
        ->and(documentoFresco($viejo->id))->toBeNull()
        ->and(Storage::disk('archivos')->exists($viejo->clave))->toBeFalse()
        ->and(documentoFresco($reciente->id))->not->toBeNull()
        ->and(Storage::disk('archivos')->exists($reciente->clave))->toBeTrue()
        ->and(documentoFresco($verificadoViejo->id))->not->toBeNull();
});

test('la limpieza está programada todos los días a las 03:30 de Lima', function () {
    $evento = collect(app(Schedule::class)->events())
        ->first(fn ($evento): bool => str_contains((string) $evento->command, 'municas:limpiar-documentos-pendientes'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('30 3 * * *')
        ->and($evento->timezone)->toBe('America/Lima')
        ->and($evento->withoutOverlapping)->toBeTrue();
});
