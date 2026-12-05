<?php

use App\Actions\Municipalidades\CorregirIdentificadorCorto;
use App\Jobs\GenerarConstancia;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Puesto;
use App\Models\VersionPostulacion;
use App\Services\AlmacenDeDocumentos;
use App\Services\GeneradorDeConstancia;
use App\Services\MunicipalidadActual;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

// Rojo esperado hasta T400: GeneradorDeConstancia (T399), GenerarConstancia y
// ConstanciaController@show (T400). Cola `sync` y `Storage::fake('archivos')` (FR-024, FR-026,
// R-88).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Convocatoria abierta y la postulación enviada (versión 1) de un postulante con DNI 12345678.
 *
 * @return array{0: Municipalidad, 1: Convocatoria, 2: Postulante, 3: Postulacion}
 */
function postulacionEnviadaConConstancia(): array
{
    $municipalidad = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Distrital de Carmen Alto']);
    $convocatoria = convocatoriaAbierta($municipalidad, cargos: ['Asistente administrativo']);
    $postulante = crearPostulante(datos: ['dni' => '12345678', 'nombres' => 'María Quispe Huamán']);
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    return [$municipalidad, $convocatoria, $postulante, postulacionDe($postulante, $convocatoria)];
}

/**
 * Versión de la postulación leída sin aislamiento.
 */
function versionNumero(Postulacion $postulacion, int $numero): VersionPostulacion
{
    return consultarSinAislamiento(fn (): VersionPostulacion => VersionPostulacion::query()->where('postulacion_id', $postulacion->id)->where('numero', $numero)->firstOrFail());
}

/**
 * Objetos guardados en el disco `archivos` (falso).
 *
 * @return list<string>
 */
function objetosGuardados(): array
{
    return Storage::disk('archivos')->allFiles();
}

test('después del envío la versión tiene su constancia en PDF', function () {
    [, $convocatoria, , $postulacion] = postulacionEnviadaConConstancia();
    $version = versionNumero($postulacion, 1);

    expect($version->constancia_clave)->toStartWith("tenants/{$convocatoria->tenant_id}/convocatorias/{$convocatoria->id}/")
        ->and($version->constancia_clave)->toEndWith('.pdf')
        ->and($version->constancia_generada_en)->not->toBeNull()
        ->and($version->constancia_bytes)->toBe(Storage::disk('archivos')->size($version->constancia_clave))
        ->and(Storage::disk('archivos')->get($version->constancia_clave))->toStartWith('%PDF-');
});

test('la constancia ocupa exactamente una página y no lleva numeración de páginas', function () {
    [$municipalidad, , , $postulacion] = postulacionEnviadaConConstancia();
    $version = versionNumero($postulacion, 1);

    app(MunicipalidadActual::class)->establecer($municipalidad);
    $generador = app(GeneradorDeConstancia::class);
    $pdf = $generador->pdf($version);
    $html = $generador->html($version);

    expect(preg_match_all('/\/Type\s*\/Page\b/', $pdf))->toBe(1)
        ->and($html)->not->toContain('PAGE_NUM')
        ->and($html)->not->toContain('PAGE_COUNT')
        ->and(mb_strtolower($html))->not->toContain('página');
});

test('la constancia muestra el código, el DNI enmascarado, la hora de Lima, la huella y el sello', function () {
    [$municipalidad, $convocatoria, , $postulacion] = postulacionEnviadaConConstancia();
    $version = versionNumero($postulacion, 1);

    app(MunicipalidadActual::class)->establecer($municipalidad);
    $html = app(GeneradorDeConstancia::class)->html($version);

    expect($html)->toContain($postulacion->codigoVisible())
        ->and($html)->toContain('****5678')
        ->and($html)->not->toContain('12345678')
        ->and($html)->toContain('María Quispe Huamán')
        ->and($html)->toContain('Municipalidad Distrital de Carmen Alto')
        ->and($html)->toContain(e(convocatoriaFresca($convocatoria)->codigo))
        ->and($html)->toContain('Asistente administrativo')
        ->and($html)->toContain($version->enviada_en->setTimezone('America/Lima')->format('d/m/Y H:i:s'))
        ->and($html)->toContain($version->huella_expediente)
        ->and($html)->toContain((string) $version->sello)
        ->and($html)->toContain('data:image/svg+xml;base64,');
});

test('generar la constancia otra vez no cambia su clave ni agrega objetos', function () {
    [$municipalidad, , , $postulacion] = postulacionEnviadaConConstancia();
    $version = versionNumero($postulacion, 1);
    $objetos = objetosGuardados();

    GenerarConstancia::dispatchSync($municipalidad->id, $version->id);

    expect(versionNumero($postulacion, 1)->constancia_clave)->toBe($version->constancia_clave)
        ->and(objetosGuardados())->toBe($objetos);
});

test('si otro proceso llena la clave mientras genera, borra su PDF y queda un solo objeto', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();
    $version = versionNumero($postulacion, 1);
    $ajena = "tenants/{$municipalidad->id}/convocatorias/{$convocatoria->id}/ganadora.pdf";

    // La versión aún sin PDF (con Queue::fake, dispatchSync no ejecutaría el trabajo).
    Storage::disk('archivos')->delete((string) $version->constancia_clave);
    enContextoGlobal(fn () => VersionPostulacion::query()->whereKey($version->id)->update(['constancia_clave' => null, 'constancia_generada_en' => null, 'constancia_bytes' => null]));

    $this->partialMock(GeneradorDeConstancia::class, function ($generador) use ($version, $ajena): void {
        $generador->shouldReceive('pdf')->once()->andReturnUsing(function () use ($version, $ajena): string {
            Storage::disk('archivos')->put($ajena, '%PDF-1.7 de otro proceso');
            VersionPostulacion::query()->whereKey($version->id)->update(['constancia_clave' => $ajena, 'constancia_bytes' => 25]);

            return '%PDF-1.7 de este proceso';
        });
    });

    GenerarConstancia::dispatchSync($municipalidad->id, $version->id);

    expect(versionNumero($postulacion, 1)->constancia_clave)->toBe($ajena)
        ->and(objetosGuardados())->toBe([$ajena]);
});

test('un nuevo despacho mientras hay uno en cola no agrega otro', function () {
    Queue::fake();
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();
    GenerarConstancia::dispatch($municipalidad->id, versionNumero($postulacion, 1)->id);

    Queue::assertPushed(GenerarConstancia::class, 1);
    Queue::assertPushedOn('constancias', GenerarConstancia::class);
});

test('cambiar después la razón social o el cargo no altera la constancia', function () {
    [$municipalidad, $convocatoria, , $postulacion] = postulacionEnviadaConConstancia();
    $version = versionNumero($postulacion, 1);

    $municipalidad->forceFill(['razon_social' => 'Municipalidad Distrital Renombrada'])->save();
    enContextoGlobal(fn () => Puesto::query()->where('convocatoria_id', $convocatoria->id)->update(['cargo' => 'Cargo renombrado']));

    app(MunicipalidadActual::class)->establecer($municipalidad->refresh());
    $html = app(GeneradorDeConstancia::class)->html($version);

    expect($html)->toContain('Municipalidad Distrital de Carmen Alto')
        ->and($html)->toContain('Asistente administrativo')
        ->and($html)->not->toContain('Renombrada')
        ->and($html)->not->toContain('Cargo renombrado');
});

test('la descarga redirige a la URL temporal en línea con el nombre de la constancia y sin caché', function () {
    [, $convocatoria, $postulante, $postulacion] = postulacionEnviadaConConstancia();
    $version = versionNumero($postulacion, 1);

    $this->partialMock(AlmacenDeDocumentos::class, function ($almacen) use ($version, $postulacion): void {
        $almacen->shouldReceive('urlDeDescarga')->once()
            ->with($version->constancia_clave, "constancia-{$postulacion->codigo}-v1")
            ->andReturn('https://archivos.example.test/constancia.pdf');
    });

    app(MunicipalidadActual::class)->limpiar();
    $respuesta = $this->actingAs($postulante->user)->get(rutaDePostulacion('constancias.show', $convocatoria, ['numero' => 1]));

    $respuesta->assertRedirect('https://archivos.example.test/constancia.pdf');
    expect((string) $respuesta->headers->get('Cache-Control'))->toContain('no-store');
});

test('sin PDF todavía redirige a la confirmación con el aviso y vuelve a despachar el trabajo', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    Queue::fake();
    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();
    Queue::assertPushed(GenerarConstancia::class, 1);

    // El trabajo en cola terminó sin PDF (p. ej. agotó sus intentos): ya no retiene el despacho.
    $version = versionNumero($postulacion, 1);
    (new UniqueLock(app(Repository::class)))->release(new GenerarConstancia($municipalidad->id, $version->id));

    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($postulante->user)
        ->get(rutaDePostulacion('constancias.show', $convocatoria, ['numero' => 1]))
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'confirmacion']))
        ->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'Estamos preparando tu constancia. Vuelve a intentarlo en unos segundos.']);

    Queue::assertPushed(GenerarConstancia::class, 2);
});

test('otro postulante recibe 404 al pedir la constancia', function () {
    [, $convocatoria] = postulacionEnviadaConConstancia();
    $otro = crearPostulante();

    app(MunicipalidadActual::class)->limpiar();
    $this->actingAs($otro->user)->get(rutaDePostulacion('constancias.show', $convocatoria, ['numero' => 1]))->assertNotFound();
});

test('al enviar la versión 2 la constancia de la versión 1 conserva su clave y su objeto', function () {
    [, $convocatoria, $postulante, $postulacion] = postulacionEnviadaConConstancia();
    $primera = versionNumero($postulacion, 1);

    enContextoGlobal(fn () => Postulacion::query()->whereKey($postulacion->id)->update(['revision' => 2]));
    enviarPostulacion($postulante, $convocatoria, 2)->assertSessionHasNoErrors();

    $segunda = versionNumero($postulacion, 2);

    expect(versionNumero($postulacion, 1)->constancia_clave)->toBe($primera->constancia_clave)
        ->and(Storage::disk('archivos')->exists($primera->constancia_clave))->toBeTrue()
        ->and($segunda->constancia_clave)->not->toBe($primera->constancia_clave)
        ->and(Storage::disk('archivos')->exists($segunda->constancia_clave))->toBeTrue();
});

test('el identificador corto no se puede corregir con constancias emitidas, así que el QR sigue llevando a la verificación', function () {
    [$municipalidad, , , $postulacion] = postulacionEnviadaConConstancia();
    $version = versionNumero($postulacion, 1);

    expect(fn () => enContextoGlobal(fn () => app(CorregirIdentificadorCorto::class)->ejecutar($municipalidad, 'otro-identificador')))
        ->toThrow(ValidationException::class);

    $municipalidad->refresh();
    app(MunicipalidadActual::class)->establecer($municipalidad);
    $verificacion = route('portal.constancias.show', [$municipalidad->slug, $postulacion->codigo]);

    expect(app(GeneradorDeConstancia::class)->html($version))->toContain($verificacion);

    app(MunicipalidadActual::class)->limpiar();
    $this->get($verificacion)->assertOk();
});
