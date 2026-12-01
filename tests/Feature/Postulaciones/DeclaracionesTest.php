<?php

use App\Enums\ClaveTextoLegal;
use App\Enums\TipoAceptacion;
use App\Enums\TipoDocumento;
use App\Models\Aceptacion;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\TextoLegal;
use App\Models\VersionPostulacion;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T418: GuardarBorrador::declaraciones() y la ruta
// postulacion.declaraciones.update (T417), y la validación y el registro de las aceptaciones en
// ConfirmarPostulacion (T418) (FR-019 a FR-022, SC-007, R-89).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Marca las declaraciones del borrador del postulante (R-89).
 *
 * @param  array<string, mixed>  $datos
 */
function marcarDeclaraciones(Postulante $postulante, Convocatoria $convocatoria, array $datos): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->patch(rutaDePostulacion('declaraciones.update', $convocatoria), $datos);
}

/**
 * Convocatoria abierta con `$formatos` formatos de declaración jurada verificados y el borrador
 * completo de un postulante nuevo, que ya marcó todo lo vigente.
 *
 * @return array{0: Municipalidad, 1: Convocatoria, 2: Postulante, 3: Postulacion, 4: list<DocumentoConvocatoria>}
 */
function borradorConFormatos(int $formatos = 0): array
{
    $municipalidad = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Distrital de Socos']);
    $convocatoria = convocatoriaAbierta($municipalidad);
    $documentos = [];

    for ($indice = 1; $indice <= $formatos; $indice++) {
        $documentos[] = documentoVerificado($convocatoria, TipoDocumento::FormatoDeclaracion, ['nombre' => "Formato {$indice}"]);
    }

    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    return [$municipalidad, $convocatoria, $postulante, $postulacion, $documentos];
}

/**
 * Lo marcado en el borrador, como lo manda el navegador al enviar.
 *
 * @return list<array{tipo: string, referencia: int, sha256: string}>
 */
function declaracionesMarcadas(Postulacion $postulacion): array
{
    return $postulacion->borrador['declaraciones'];
}

/**
 * El texto vigente de esa clave que cargó la migración.
 */
function textoDeLaClave(ClaveTextoLegal $clave): TextoLegal
{
    return TextoLegal::query()->where('clave', $clave)->orderByDesc('vigente_desde')->firstOrFail();
}

test('el asistente muestra los textos vigentes rellenados con la municipalidad y los formatos verificados con su huella', function () {
    [, $convocatoria, $postulante, , [$formato]] = borradorConFormatos(1);
    documentoVerificado($convocatoria);

    app(MunicipalidadActual::class)->limpiar();
    $props = propsDeInertia($this->actingAs($postulante->user)->get(rutaDePostulacion('show', $convocatoria, ['paso' => 'declaraciones']))->assertOk());

    $textos = collect($props['textos_legales'])->keyBy('clave');
    $consentimiento = $textos['consentimiento_datos'];

    expect($textos->keys()->all())->toBe(array_map(fn (ClaveTextoLegal $clave): string => $clave->value, ClaveTextoLegal::cases()))
        ->and($consentimiento['contenido'])->toContain('Municipalidad Distrital de Socos')
        ->and($consentimiento['contenido'])->not->toContain('{municipalidad}')
        ->and($consentimiento['sha256'])->toBe(hash('sha256', $consentimiento['contenido']))
        ->and($consentimiento['tipo'])->toBe('consentimiento_datos')
        ->and($textos['dj_nepotismo']['tipo'])->toBe('declaracion_ley')
        ->and($props['convocatoria']['formatos'])->toBe([
            ['id' => $formato->id, 'nombre' => 'Formato 1', 'sha256' => $formato->sha256],
        ]);
});

test('marcar las declaraciones guarda el borrador y sube la revisión', function () {
    [, $convocatoria, $postulante, $completo] = borradorConFormatos(1);
    $marcadas = declaracionesMarcadas($completo);
    enContextoGlobal(fn () => Postulacion::query()->whereKey($completo->id)->update(['borrador' => json_encode(['respuestas' => [], 'bonificaciones' => [], 'declaraciones' => []])]));

    marcarDeclaraciones($postulante, $convocatoria, ['declaraciones' => $marcadas, 'revision' => $completo->revision])
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'expediente']));

    $guardada = postulacionDe($postulante, $convocatoria);

    expect($guardada->revision)->toBe($completo->revision + 1)
        ->and($guardada->borrador['declaraciones'])->toBe($marcadas);
});

test('marcar un formato de otra convocatoria responde 422', function () {
    [$municipalidad, $convocatoria, $postulante, $postulacion] = borradorConFormatos();
    $ajeno = documentoVerificado(convocatoriaAbierta($municipalidad), TipoDocumento::FormatoDeclaracion);

    marcarDeclaraciones($postulante, $convocatoria, [
        'declaraciones' => [['tipo' => 'formato_convocatoria', 'referencia' => $ajeno->id, 'sha256' => $ajeno->sha256]],
        'revision' => $postulacion->revision,
    ])->assertSessionHasErrors('declaraciones.0');

    expect(postulacionDe($postulante, $convocatoria)->revision)->toBe($postulacion->revision);
});

test('enviar sin una declaración o sin el consentimiento responde 422 en aceptaciones con lo que falta', function (ClaveTextoLegal $clave, Closure $datos) {
    [, $convocatoria, $postulante, $postulacion] = borradorConFormatos();

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision, $datos($postulacion, textoDeLaClave($clave)))
        ->assertSessionHasErrors(['aceptaciones' => 'Lee y acepta «'.textoDeLaClave($clave)->titulo.'».']);

    expect(versionesDe($postulacion))->toBe([]);
})->with([
    'sin una declaración' => [ClaveTextoLegal::DjNepotismo, fn (Postulacion $postulacion, TextoLegal $texto): array => [
        'aceptaciones' => array_values(array_filter(declaracionesMarcadas($postulacion), fn (array $marcada): bool => $marcada['referencia'] !== $texto->id)),
    ]],
    'sin el consentimiento' => [ClaveTextoLegal::ConsentimientoDatos, fn (): array => ['consentimiento' => false]],
]);

test('con todo aceptado, el envío registra una aceptación por declaración, por formato y por el consentimiento', function () {
    [, $convocatoria, $postulante, $postulacion, $formatos] = borradorConFormatos(2);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.23']);
    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    [$version] = versionesDe($postulacion);
    $aceptaciones = consultarSinAislamiento(fn () => Aceptacion::query()->where('version_postulacion_id', $version->id)->get());
    $razonSocial = 'Municipalidad Distrital de Socos';
    $huellaDe = fn (Aceptacion $aceptacion): string => $aceptacion->tipo === TipoAceptacion::FormatoConvocatoria
        ? (string) collect($formatos)->firstOrFail(fn (DocumentoConvocatoria $formato): bool => $formato->id === $aceptacion->documento_convocatoria_id)->sha256
        : hash('sha256', str_replace('{municipalidad}', $razonSocial, TextoLegal::query()->findOrFail($aceptacion->texto_legal_id)->contenido));

    expect($aceptaciones)->toHaveCount(4 + 2 + 1)
        ->and($aceptaciones->countBy(fn (Aceptacion $aceptacion): string => $aceptacion->tipo->value)->all())
        ->toEqual(['declaracion_ley' => 4, 'formato_convocatoria' => 2, 'consentimiento_datos' => 1]);

    foreach ($aceptaciones as $aceptacion) {
        expect($aceptacion->aceptada_en->equalTo($version->enviada_en))->toBeTrue()
            ->and($aceptacion->ip)->toBe('198.51.100.23')
            ->and($aceptacion->postulante_id)->toBe($postulante->id)
            ->and($aceptacion->sha256_contenido)->toBe($huellaDe($aceptacion));
    }
});

test('el contenido de la versión incluye las aceptaciones con su versión o su formato', function () {
    [, $convocatoria, $postulante, $postulacion, [$formato]] = borradorConFormatos(1);

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    [$version] = versionesDe($postulacion);
    $deTexto = fn (ClaveTextoLegal $clave): array => [
        'tipo' => $clave === ClaveTextoLegal::ConsentimientoDatos ? 'consentimiento_datos' : 'declaracion_ley',
        'clave' => $clave->value,
        'version' => '2026-12',
        'sha256' => hash('sha256', str_replace('{municipalidad}', 'Municipalidad Distrital de Socos', textoDeLaClave($clave)->contenido)),
    ];
    $leyes = collect(ClaveTextoLegal::cases())
        ->reject(fn (ClaveTextoLegal $clave): bool => $clave === ClaveTextoLegal::ConsentimientoDatos)
        ->sortBy(fn (ClaveTextoLegal $clave): int => textoDeLaClave($clave)->id)
        ->map($deTexto)->values()->all();

    expect(conClavesOrdenadas($version->contenido['aceptaciones']))->toBe(conClavesOrdenadas([
        ...$leyes,
        ['tipo' => 'formato_convocatoria', 'documento' => $formato->id, 'sha256' => $formato->sha256],
        $deTexto(ClaveTextoLegal::ConsentimientoDatos),
    ]));
});

test('un texto que cambia de versión entre que se marca y se envía responde 422 y pide volver a leerlo', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConFormatos();
    $contenido = 'Nueva redacción de la declaración de veracidad.';

    TextoLegal::query()->create([
        'clave' => ClaveTextoLegal::DjVeracidad,
        'version' => '2027-01',
        'titulo' => 'Declaración jurada de veracidad (2027)',
        'contenido' => $contenido,
        'sha256' => hash('sha256', $contenido),
        'vigente_desde' => horaDeLaBd(),
    ]);

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)
        ->assertSessionHasErrors(['aceptaciones' => 'Una declaración cambió; vuelve a leerla.']);

    expect(versionesDe($postulacion))->toBe([]);
});

test('aceptar al enviar un formato de otra convocatoria responde 422', function () {
    [$municipalidad, $convocatoria, $postulante, $postulacion] = borradorConFormatos();
    $ajeno = documentoVerificado(convocatoriaAbierta($municipalidad), TipoDocumento::FormatoDeclaracion);

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision, ['aceptaciones' => [
        ...declaracionesMarcadas($postulacion),
        ['tipo' => 'formato_convocatoria', 'referencia' => $ajeno->id, 'sha256' => $ajeno->sha256],
    ]])->assertSessionHasErrors(['aceptaciones' => 'Aceptaste un documento que no es de esta convocatoria.']);

    expect(versionesDe($postulacion))->toBe([]);
});

test('una aceptación registrada no se puede cambiar ni borrar', function () {
    $aceptacion = enContextoGlobal(fn (): Aceptacion => Aceptacion::factory()->create());

    expect(fn () => enContextoGlobal(fn () => $aceptacion->update(['ip' => '192.0.2.1'])))->toThrow(LogicException::class)
        ->and(fn () => enContextoGlobal(fn () => $aceptacion->delete()))->toThrow(LogicException::class);

    expect(consultarSinAislamiento(fn () => Aceptacion::query()->whereKey($aceptacion->id)->value('ip')))->toBe('203.0.113.10')
        ->and(consultarSinAislamiento(fn () => VersionPostulacion::query()->whereKey($aceptacion->version_postulacion_id)->exists()))->toBeTrue();
});
