<?php

use App\Enums\TipoBonificacion;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Sustento;
use App\Services\GeneradorDeConstancia;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T435: GuardarBorrador::bonificaciones(), la ruta
// postulacion.bonificaciones.update y el destino `bonificacion` de la subida (FR-018, R-87).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Convocatoria abierta con esas bonificaciones activas y un borrador completo sin bonificaciones.
 *
 * @return array{0: Municipalidad, 1: Convocatoria, 2: Postulante, 3: Postulacion}
 */
function borradorConBonificaciones(bool $discapacidad = true, bool $ffaa = true): array
{
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad, atributos: [
        'bonificacion_discapacidad' => $discapacidad,
        'bonificacion_ffaa' => $ffaa,
    ]);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    return [$municipalidad, $convocatoria, $postulante, $postulacion];
}

/**
 * Marca las bonificaciones como el paso «Expediente», con la revisión actual del borrador.
 *
 * @param  list<string>  $tipos
 * @param  array<string, mixed>  $datos
 */
function guardarBonificaciones(Postulante $postulante, Convocatoria $convocatoria, array $tipos, array $datos = []): TestResponse
{
    $revision = postulacionDe($postulante, $convocatoria)?->revision;

    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->patch(rutaDePostulacion('bonificaciones.update', $convocatoria), [
        'bonificaciones' => $tipos,
        'revision' => $revision,
        ...$datos,
    ]);
}

function sustentoDeBonificacion(Postulacion $postulacion, TipoBonificacion $tipo): Sustento
{
    return enContextoGlobal(fn (): Sustento => Sustento::factory()->de($postulacion)->paraBonificacion($tipo)->verificado()->create());
}

function cambiarBonificacionesActivas(Convocatoria $convocatoria, bool $discapacidad, bool $ffaa): void
{
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update([
        'bonificacion_discapacidad' => $discapacidad,
        'bonificacion_ffaa' => $ffaa,
    ]));
}

test('marcar una bonificación activa la guarda en el borrador y sube la revisión', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones(discapacidad: false);

    guardarBonificaciones($postulante, $convocatoria, ['ffaa'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'expediente']));

    $guardada = postulacionDe($postulante, $convocatoria);

    expect($guardada->borrador['bonificaciones'])->toBe(['ffaa'])
        ->and($guardada->borrador['respuestas'])->toEqual($postulacion->borrador['respuestas'])
        ->and($guardada->revision)->toBe($postulacion->revision + 1);
});

test('una bonificación inactiva o desconocida enviada por manipulación da 422 y no cambia nada', function (string $tipo) {
    [, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones(discapacidad: false);
    $datos = ['bonificaciones' => ['ffaa', $tipo], 'revision' => $postulacion->revision];

    app(MunicipalidadActual::class)->limpiar();

    test()->actingAs($postulante->user)
        ->patchJson(rutaDePostulacion('bonificaciones.update', $convocatoria), $datos)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['bonificaciones.1']);

    expect(postulacionDe($postulante, $convocatoria)->revision)->toBe($postulacion->revision)
        ->and(postulacionDe($postulante, $convocatoria)->borrador['bonificaciones'])->toBe([]);
})->with([
    'inactiva en la convocatoria' => ['discapacidad'],
    'desconocida' => ['veterano'],
]);

test('con la revisión de otra ventana o tras el cierre no se guarda', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones();

    guardarBonificaciones($postulante, $convocatoria, ['ffaa'], ['revision' => $postulacion->revision - 1])
        ->assertSessionHasErrors('revision');

    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));

    guardarBonificaciones($postulante, $convocatoria, ['ffaa'])->assertSessionHasErrors('plazo');

    expect(postulacionDe($postulante, $convocatoria)->borrador['bonificaciones'])->toBe([]);
});

test('el sustento de una bonificación se sube solo si está activa y marcada', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones(discapacidad: false);

    iniciarSubidaDeSustento($postulante, $convocatoria, ['bonificacion' => 'ffaa'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['bonificacion']);
    iniciarSubidaDeSustento($postulante, $convocatoria, ['bonificacion' => 'discapacidad'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['bonificacion']);

    expect(postulacionDe($postulante, $convocatoria)->revision)->toBe($postulacion->revision);

    guardarBonificaciones($postulante, $convocatoria, ['ffaa'])->assertSessionHasNoErrors();

    $respuesta = iniciarSubidaDeSustento($postulante, $convocatoria, ['bonificacion' => 'ffaa'])->assertOk();
    $sustento = consultarSinAislamiento(fn (): Sustento => Sustento::query()->findOrFail($respuesta->json('sustento.id')));

    expect($sustento->bonificacion)->toBe(TipoBonificacion::Ffaa)
        ->and($sustento->requisito_id)->toBeNull()
        ->and($sustento->postulacion_id)->toBe($postulacion->id)
        ->and($sustento->tenant_id)->toBe($convocatoria->tenant_id);
});

test('la subida exige un solo destino: requisito o bonificación', function () {
    [, $convocatoria, $postulante] = borradorConBonificaciones();
    $requisito = enContextoGlobal(fn () => puestoDe($convocatoria)->requisitos()->firstOrFail());
    guardarBonificaciones($postulante, $convocatoria, ['ffaa'])->assertSessionHasNoErrors();

    iniciarSubidaDeSustento($postulante, $convocatoria, ['requisito_id' => $requisito->id, 'bonificacion' => 'ffaa'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['bonificacion']);
    iniciarSubidaDeSustento($postulante, $convocatoria, [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['requisito_id']);
});

test('una bonificación marcada sin sustento bloquea el envío', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones();
    guardarBonificaciones($postulante, $convocatoria, ['discapacidad'])->assertSessionHasNoErrors();

    enviarPostulacion($postulante, $convocatoria, postulacionDe($postulante, $convocatoria)->revision)
        ->assertSessionHasErrors(['completitud' => 'Adjunta el sustento en PDF de la bonificación «Persona con discapacidad».']);

    expect(versionesDe($postulacion))->toBe([]);
});

test('la versión, la constancia, el expediente y la exportación muestran las bonificaciones declaradas', function () {
    [$municipalidad, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones();
    guardarBonificaciones($postulante, $convocatoria, ['ffaa'])->assertSessionHasNoErrors();
    $sustento = sustentoDeBonificacion($postulacion, TipoBonificacion::Ffaa);

    enviarPostulacion($postulante, $convocatoria, postulacionDe($postulante, $convocatoria)->revision)->assertSessionHasNoErrors();

    $version = versionesDe($postulacion)[0];

    expect($version->bonificacion_ffaa)->toBeTrue()
        ->and($version->bonificacion_discapacidad)->toBeFalse()
        ->and(conClavesOrdenadas($version->contenido['bonificaciones']))->toBe([[
            'sustentos' => [[
                'id' => $sustento->id,
                'nombre' => $sustento->nombre,
                'sha256' => $sustento->sha256_declarado,
                'tamano' => $sustento->tamano_declarado_bytes,
            ]],
            'tipo' => 'ffaa',
        ]])
        ->and(consultarSinAislamiento(fn () => $version->sustentos()->pluck('sustentos.id')->all()))->toContain($sustento->id);

    app(MunicipalidadActual::class)->establecer($municipalidad);
    expect(app(GeneradorDeConstancia::class)->html($version))->toContain('Licenciado de las Fuerzas Armadas');

    app(MunicipalidadActual::class)->limpiar();
    $expediente = propsDeInertia(test()->actingAs($postulante->user)->get(rutaDePostulacion('show', $convocatoria)))['expediente'];

    expect($expediente['bonificaciones'])->toHaveCount(1)
        ->and($expediente['bonificaciones'][0]['etiqueta'])->toBe('Licenciado de las Fuerzas Armadas')
        ->and($expediente['bonificaciones'][0]['sustentos'][0]['id'])->toBe($sustento->id);

    $rrhh = rrhhDeConvocatorias($municipalidad);
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));
    app(MunicipalidadActual::class)->limpiar();

    $csv = test()->actingAs($rrhh)->get(route('seleccion.postulaciones.exportar', [$municipalidad->slug, $convocatoria->id]))->assertOk()->streamedContent();

    expect($csv)->toContain('Bonificaciones')->toContain('"Licenciado de las Fuerzas Armadas"');
});

test('sin bonificaciones la versión queda sin banderas y la constancia dice «Ninguna»', function () {
    [$municipalidad, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones(discapacidad: false, ffaa: false);

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    $version = versionesDe($postulacion)[0];
    app(MunicipalidadActual::class)->establecer($municipalidad);

    expect($version->bonificacion_ffaa)->toBeFalse()
        ->and($version->bonificacion_discapacidad)->toBeFalse()
        ->and($version->contenido['bonificaciones'])->toBe([])
        ->and(app(GeneradorDeConstancia::class)->html($version))->toContain('<th>Bonificaciones declaradas</th><td>Ninguna</td>');
});

test('desmarcar una bonificación desvincula solo sus sustentos', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones();
    guardarBonificaciones($postulante, $convocatoria, ['discapacidad', 'ffaa'])->assertSessionHasNoErrors();
    $discapacidad = sustentoDeBonificacion($postulacion, TipoBonificacion::Discapacidad);
    $ffaa = sustentoDeBonificacion($postulacion, TipoBonificacion::Ffaa);
    $delRequisito = consultarSinAislamiento(fn (): int => Sustento::query()->where('postulacion_id', $postulacion->id)->whereNotNull('requisito_id')->whereNull('desvinculado_en')->count());

    guardarBonificaciones($postulante, $convocatoria, ['ffaa'])->assertSessionHasNoErrors();

    expect(consultarSinAislamiento(fn () => Sustento::query()->findOrFail($discapacidad->id))->desvinculado_en)->not->toBeNull()
        ->and(consultarSinAislamiento(fn () => Sustento::query()->findOrFail($ffaa->id))->desvinculado_en)->toBeNull()
        ->and(consultarSinAislamiento(fn (): int => Sustento::query()->where('postulacion_id', $postulacion->id)->whereNotNull('requisito_id')->whereNull('desvinculado_en')->count()))->toBe($delRequisito);
});

test('una bonificación que la convocatoria desactivó después de marcarla no entra en la versión', function () {
    [, $convocatoria, $postulante, $postulacion] = borradorConBonificaciones();
    guardarBonificaciones($postulante, $convocatoria, ['discapacidad'])->assertSessionHasNoErrors();
    $sustento = sustentoDeBonificacion($postulacion, TipoBonificacion::Discapacidad);
    cambiarBonificacionesActivas($convocatoria, discapacidad: false, ffaa: true);

    enviarPostulacion($postulante, $convocatoria, postulacionDe($postulante, $convocatoria)->revision)->assertSessionHasNoErrors();

    $version = versionesDe($postulacion)[0];

    expect($version->bonificacion_discapacidad)->toBeFalse()
        ->and($version->contenido['bonificaciones'])->toBe([])
        ->and(consultarSinAislamiento(fn () => $version->sustentos()->pluck('sustentos.id')->all()))->not->toContain($sustento->id);
});

test('quien no tiene postulación en la convocatoria no puede marcar bonificaciones', function () {
    [, $convocatoria, , $postulacion] = borradorConBonificaciones();
    $otro = crearPostulante();

    app(MunicipalidadActual::class)->limpiar();

    test()->actingAs($otro->user)
        ->patch(rutaDePostulacion('bonificaciones.update', $convocatoria), ['bonificaciones' => ['ffaa'], 'revision' => $postulacion->revision])
        ->assertNotFound();
});
