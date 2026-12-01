<?php

use App\Enums\EstadoSustento;
use App\Jobs\VerificarSustento;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Services\AlmacenDeDocumentos;
use App\Services\MunicipalidadActual;
use Database\Factories\SustentoFactory;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T412: IniciarSubidaDeSustento, ConfirmarSubidaDeSustento, QuitarSustento y
// SustentoController (T411), y VerificarSustento (T412). Con `Storage::fake('archivos')`
// (FR-014 a FR-016, R-87).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Borrador completo y su primer requisito (formación).
 *
 * @return array{0: Municipalidad, 1: Convocatoria, 2: Postulante, 3: Postulacion, 4: Requisito}
 */
function borradorParaSustentos(): array
{
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $puesto = puestoDe($convocatoria);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, $puesto);
    $requisito = enContextoGlobal(fn (): Requisito => $puesto->requisitos()->firstOrFail());

    return [$municipalidad, $convocatoria, $postulante, $postulacion, $requisito];
}

/**
 * Inicia, sube y confirma un sustento con ese contenido (el navegador declara su SHA-256).
 */
function subirSustento(Postulante $postulante, Convocatoria $convocatoria, Requisito $requisito, string $contenido, ?string $declarado = null): Sustento
{
    $inicio = iniciarSubidaDeSustento($postulante, $convocatoria, [
        'requisito_id' => $requisito->id,
        'tamano_bytes' => strlen($contenido),
        'sha256' => $declarado ?? hash('sha256', $contenido),
    ])->assertOk();

    $sustento = sustentoFresco($inicio->json('sustento.id'));
    Storage::disk('archivos')->put($sustento->clave, $contenido);

    confirmarSustento($postulante, $convocatoria, $sustento)->assertOk();

    return sustentoFresco($sustento->id);
}

function confirmarSustento(Postulante $postulante, Convocatoria $convocatoria, Sustento $sustento): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->postJson(rutaDePostulacion('sustentos.confirmar', $convocatoria, ['sustento' => $sustento->id]));
}

function sustentoFresco(int $id): Sustento
{
    return consultarSinAislamiento(fn (): Sustento => Sustento::query()->findOrFail($id));
}

test('iniciar la subida devuelve la URL prefirmada, la clave del expediente y la revisión nueva', function () {
    [$municipalidad, $convocatoria, $postulante, $postulacion, $requisito] = borradorParaSustentos();

    $respuesta = iniciarSubidaDeSustento($postulante, $convocatoria, ['requisito_id' => $requisito->id, 'nombre' => "título\u{0007}/final.pdf"])
        ->assertOk()
        ->assertJsonStructure(['sustento' => ['id', 'estado'], 'revision', 'url', 'headers', 'vence_en']);

    $sustento = sustentoFresco($respuesta->json('sustento.id'));

    expect($sustento->clave)->toMatch("#^tenants/{$municipalidad->id}/convocatorias/{$convocatoria->id}/[0-9a-f-]{36}\\.pdf$#")
        ->and($sustento->estado)->toBe(EstadoSustento::Pendiente)
        ->and($sustento->nombre)->toBe('título-final.pdf')
        ->and($sustento->requisito_id)->toBe($requisito->id)
        ->and($respuesta->json('revision'))->toBe($postulacion->revision + 1)
        ->and(postulacionDe($postulante, $convocatoria)->revision)->toBe($postulacion->revision + 1);
});

test('tras un envío, añadir solo un archivo y reenviar crea una versión nueva', function () {
    [, $convocatoria, $postulante, $postulacion, $requisito] = borradorParaSustentos();

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();
    subirSustento($postulante, $convocatoria, $requisito, pdfConPaginas());
    enviarPostulacion($postulante, $convocatoria, postulacionDe($postulante, $convocatoria)->revision)->assertSessionHasNoErrors();

    expect(array_map(fn ($version) => $version->numero, versionesDe($postulacion)))->toBe([1, 2]);
});

test('el trabajo deja el sustento en una clave nueva y borra la original: escribir después en la original no cambia el expediente', function () {
    [, $convocatoria, $postulante, , $requisito] = borradorParaSustentos();
    $inicio = iniciarSubidaDeSustento($postulante, $convocatoria, ['requisito_id' => $requisito->id, 'tamano_bytes' => strlen(pdfConPaginas()), 'sha256' => hash('sha256', pdfConPaginas())]);
    $original = sustentoFresco($inicio->json('sustento.id'))->clave;
    Storage::disk('archivos')->put($original, pdfConPaginas());

    confirmarSustento($postulante, $convocatoria, sustentoFresco($inicio->json('sustento.id')))->assertOk();
    $verificado = sustentoFresco($inicio->json('sustento.id'));
    Storage::disk('archivos')->put($original, '%PDF-1.7 otro contenido');

    expect($verificado->estado)->toBe(EstadoSustento::Verificado)
        ->and($verificado->clave)->not->toBe($original)
        ->and($verificado->clave)->toStartWith(dirname($original).'/')
        ->and(Storage::disk('archivos')->get($verificado->clave))->toBe(pdfConPaginas());
});

test('los límites del archivo y del expediente responden 422 con el espacio restante', function (Closure $preparar, array $datos, string $campo, string $mensaje) {
    [, $convocatoria, $postulante, $postulacion, $requisito] = borradorParaSustentos();
    enContextoGlobal(fn () => $preparar($postulacion, $requisito));

    iniciarSubidaDeSustento($postulante, $convocatoria, ['requisito_id' => $requisito->id, ...$datos])
        ->assertStatus(422)
        ->assertJsonValidationErrors([$campo => $mensaje]);

    expect(postulacionDe($postulante, $convocatoria)->revision)->toBe($postulacion->revision);
})->with([
    'más de 10 MB' => [fn () => null, ['tamano_bytes' => 10 * 1048576 + 1], 'tamano_bytes', 'El archivo supera el tamaño máximo de 10 MB.'],
    'más de 50 MB en el expediente' => [
        // El borrador completo ya tiene un sustento verificado pequeño en formación.
        fn (Postulacion $postulacion, Requisito $requisito) => Sustento::factory()->de($postulacion)->paraRequisito($requisito)->verificado()->count(4)->create(['tamano_declarado_bytes' => 10 * 1048576]),
        ['tamano_bytes' => 10 * 1048576],
        'tamano_bytes',
        'Tu expediente no puede pasar de 50 MB; te quedan 10 MB.',
    ],
    'el archivo 41' => [
        fn (Postulacion $postulacion, Requisito $requisito) => Sustento::factory()->de($postulacion)->paraRequisito($requisito)->verificado()->count(39)->create(),
        [],
        'archivos',
        'Tu expediente ya tiene 40 archivos, el máximo permitido.',
    ],
    'una huella que no es SHA-256' => [fn () => null, ['sha256' => 'no-es-hex'], 'sha256', 'La huella del archivo no es válida.'],
]);

test('confirmar deja el sustento subido y despacha la verificación en la cola verificacion', function () {
    Queue::fake();
    [, $convocatoria, $postulante, , $requisito] = borradorParaSustentos();
    $sustento = sustentoFresco(iniciarSubidaDeSustento($postulante, $convocatoria, ['requisito_id' => $requisito->id])->json('sustento.id'));

    confirmarSustento($postulante, $convocatoria, $sustento)->assertOk()->assertExactJson(['estado' => 'subido']);

    expect(sustentoFresco($sustento->id)->estado)->toBe(EstadoSustento::Subido)
        ->and(sustentoFresco($sustento->id)->subido_en)->not->toBeNull();
    Queue::assertPushedOn('verificacion', VerificarSustento::class);
});

test('el trabajo verifica el PDF con sus páginas, o lo rechaza con el motivo y borra el objeto', function (Closure $contenido, ?string $motivo) {
    [, $convocatoria, $postulante, , $requisito] = borradorParaSustentos();
    [$bytes, $declarado] = $contenido();

    $sustento = subirSustento($postulante, $convocatoria, $requisito, $bytes, $declarado);

    if ($motivo === null) {
        expect($sustento->estado)->toBe(EstadoSustento::Verificado)
            ->and($sustento->paginas)->toBe(3)
            ->and($sustento->tamano_bytes)->toBe(strlen($bytes))
            ->and($sustento->sha256)->toBe(hash('sha256', $bytes))
            ->and(auditoriasDe('sustento.verificado'))->toHaveCount(1);

        return;
    }

    expect($sustento->estado)->toBe(EstadoSustento::Rechazado)
        ->and($sustento->motivo_rechazo)->toBe($motivo)
        ->and(Storage::disk('archivos')->exists($sustento->clave))->toBeFalse()
        ->and(auditoriasDe('sustento.rechazado'))->toHaveCount(1)
        ->and(json_encode(auditoriasDe('sustento.rechazado')[0]->detalle))->not->toContain((string) $postulante->dni);
})->with([
    'PDF válido' => [fn () => [pdfConPaginas(3), null], null],
    'SHA-256 distinto del declarado' => [fn () => [pdfConPaginas(), str_repeat('b', 64)], 'El archivo cambió durante la subida. Súbelo otra vez.'],
    'JPEG con extensión .pdf' => [fn () => ["\xFF\xD8\xFF\xE0JFIF falso", null], 'El archivo no es un PDF.'],
    'PDF con contraseña' => [fn () => ["%PDF-1.7\n1 0 obj\n<< /Encrypt 2 0 R >>\nendobj\n%%EOF\n", null], 'El PDF tiene contraseña. Súbelo sin contraseña.'],
]);

test('un sustento que ya no está subido no se toca', function () {
    [$municipalidad, , , $postulacion, $requisito] = borradorParaSustentos();
    $sustento = enContextoGlobal(fn (): Sustento => Sustento::factory()->de($postulacion)->paraRequisito($requisito)->rechazado()->create());

    VerificarSustento::dispatchSync($municipalidad->id, $sustento->id);

    expect(sustentoFresco($sustento->id)->estado)->toBe(EstadoSustento::Rechazado)
        ->and(sustentoFresco($sustento->id)->clave)->toBe($sustento->clave);
});

test('quitar un sustento lo desvincula del borrador y sube la revisión', function () {
    [, $convocatoria, $postulante, $postulacion, $requisito] = borradorParaSustentos();
    $sustento = enContextoGlobal(fn (): Sustento => Sustento::query()->where('requisito_id', $requisito->id)->firstOrFail());

    $this->actingAs($postulante->user)
        ->delete(rutaDePostulacion('sustentos.destroy', $convocatoria, ['sustento' => $sustento->id]))
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'expediente']));

    expect(sustentoFresco($sustento->id)->desvinculado_en)->not->toBeNull()
        ->and(postulacionDe($postulante, $convocatoria)->revision)->toBe($postulacion->revision + 1);
});

test('el envío se bloquea con un sustento subiendo o rechazado', function (Closure $estado, string $mensaje) {
    [, $convocatoria, $postulante, $postulacion, $requisito] = borradorParaSustentos();
    enContextoGlobal(fn () => $estado(Sustento::factory()->de($postulacion)->paraRequisito($requisito))->create(['nombre' => 'anexo.pdf']));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasErrors(['completitud' => $mensaje]);
})->with([
    'subiendo' => [fn (SustentoFactory $fabrica) => $fabrica->pendiente(), 'Espera a que termine de subir «anexo.pdf».'],
    'rechazado' => [fn (SustentoFactory $fabrica) => $fabrica->rechazado(), 'Reemplaza o quita «anexo.pdf»: fue rechazado.'],
]);

test('un rechazo posterior al envío se ve en la versión sin anularla', function () {
    [$municipalidad, $convocatoria, $postulante, $postulacion, $requisito] = borradorParaSustentos();
    $subido = enContextoGlobal(fn (): Sustento => Sustento::factory()->de($postulacion)->paraRequisito($requisito)->subido()->create());

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();
    Storage::disk('archivos')->put($subido->clave, 'no es un PDF');
    VerificarSustento::dispatchSync($municipalidad->id, $subido->id);

    $version = versionesDe($postulacion)[0];
    $enLaVersion = consultarSinAislamiento(fn () => $version->sustentos()->pluck('sustentos.estado', 'sustentos.id')->all());

    expect(postulacionDe($postulante, $convocatoria)->version_vigente_id)->toBe($version->id)
        ->and($enLaVersion[$subido->id])->toBe(EstadoSustento::Rechazado);
});

test('ver un sustento redirige en línea solo si es del postulante', function () {
    [, $convocatoria, $postulante, $postulacion, $requisito] = borradorParaSustentos();
    $sustento = enContextoGlobal(fn (): Sustento => Sustento::query()->where('requisito_id', $requisito->id)->firstOrFail());
    $otro = crearPostulante();
    borradorCompletoDe($otro, puestoDe($convocatoria));

    $this->partialMock(AlmacenDeDocumentos::class, function ($almacen) use ($sustento): void {
        $almacen->shouldReceive('urlDeDescarga')->once()->with($sustento->clave, 'sustento')->andReturn('https://archivos.example.test/sustento.pdf');
    });

    app(MunicipalidadActual::class)->limpiar();
    $propio = $this->actingAs($postulante->user)->get(rutaDePostulacion('sustentos.show', $convocatoria, ['sustento' => $sustento->id]));
    app(MunicipalidadActual::class)->limpiar();
    $ajeno = $this->actingAs($otro->user)->get(rutaDePostulacion('sustentos.show', $convocatoria, ['sustento' => $sustento->id]));

    $propio->assertRedirect('https://archivos.example.test/sustento.pdf');
    expect((string) $propio->headers->get('Cache-Control'))->toContain('no-store');
    $ajeno->assertNotFound();
});
