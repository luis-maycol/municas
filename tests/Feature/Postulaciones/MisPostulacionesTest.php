<?php

use App\Enums\CargoComite;
use App\Enums\EstadoMunicipalidad;
use App\Enums\EstadoSustento;
use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Sustento;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T427: PostulacionesDelPostulante::listar() (T426), la ruta
// postulante.postulaciones.index y la prop `expediente` del asistente (T427) (FR-027, FR-028,
// R-91). La hora se fija respecto de `SELECT CURRENT_TIMESTAMP(6)`, nunca con travelTo().

beforeEach(function () {
    Storage::fake('archivos');
});

function verMisPostulaciones(Postulante $postulante): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->get(route('postulante.postulaciones.index'));
}

/**
 * Filas de «Mis postulaciones» tal como llegan a la página.
 *
 * @return list<array<string, mixed>>
 */
function filasDeMisPostulaciones(Postulante $postulante): array
{
    return propsDeInertia(verMisPostulaciones($postulante)->assertOk())['postulaciones'];
}

/**
 * Postulación del postulante en una convocatoria nueva de esa municipalidad que cierra en
 * `$cierreEnDias` (negativo: ya cerró), en el estado pedido de la factory.
 *
 * @return array{0: Convocatoria, 1: Postulacion}
 */
function postulacionEn(Postulante $postulante, Municipalidad $municipalidad, int $cierreEnDias, string $estado): array
{
    $ahora = horaDeLaBd();
    $cierre = $ahora->addDays($cierreEnDias);
    $convocatoria = convocatoriaAbierta($municipalidad, $cierre, plazosDePostulacion($cierre->subDays(5), $cierre));
    $puesto = puestoDe($convocatoria);

    $postulacion = enContextoGlobal(fn (): Postulacion => Postulacion::factory()
        ->de($puesto)
        ->{$estado}()
        ->create(['postulante_id' => $postulante->id])
        ->refresh());

    return [$convocatoria, $postulacion];
}

test('lista las postulaciones de dos municipalidades, con el cierre más próximo primero', function () {
    $huamanga = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Provincial de Huamanga']);
    $carmen = Municipalidad::factory()->create(['razon_social' => 'Municipalidad Distrital de Carmen Alto']);
    $postulante = crearPostulante();

    [$lejana] = postulacionEn($postulante, $huamanga, 6, 'borrador');
    [$cerradaAntigua] = postulacionEn($postulante, $carmen, -4, 'enviada');
    [$proxima] = postulacionEn($postulante, $carmen, 1, 'enviada');
    [$cerradaReciente] = postulacionEn($postulante, $huamanga, -1, 'retirada');

    $filas = filasDeMisPostulaciones($postulante);

    // Primero las que aún no cierran (la más próxima arriba) y después las cerradas, de la más
    // reciente a la más antigua.
    expect(array_column(array_column($filas, 'convocatoria'), 'id'))
        ->toBe([$proxima->id, $lejana->id, $cerradaReciente->id, $cerradaAntigua->id])
        ->and($filas[0]['municipalidad'])->toBe(['slug' => $carmen->slug, 'razon_social' => $carmen->razon_social, 'estado' => 'activa'])
        ->and($filas[1]['municipalidad']['slug'])->toBe($huamanga->slug);
});

test('muestra el estado de la postulación, el estado efectivo, los cambios sin enviar y los sustentos rechazados', function () {
    $municipalidad = Municipalidad::factory()->create();
    $postulante = crearPostulante();

    [$convocatoria, $enviada] = postulacionEn($postulante, $municipalidad, 1, 'enviada');
    [, $borrador] = postulacionEn($postulante, $municipalidad, 2, 'borrador');
    // Guardada «en postulación», pero el cierre ya pasó: se muestra cerrada (R-64).
    [, $retirada] = postulacionEn($postulante, $municipalidad, -1, 'retirada');

    enContextoGlobal(function () use ($enviada): void {
        $version = $enviada->versiones()->firstOrFail();
        $requisito = $enviada->puesto->requisitos()->firstOrFail();
        $rechazado = Sustento::factory()->de($enviada)->paraRequisito($requisito)->rechazado()->create();
        $version->sustentos()->attach($rechazado->id);

        $enviada->forceFill(['revision' => $enviada->revision + 1])->save();
    });

    [$fila, $filaBorrador, $filaRetirada] = filasDeMisPostulaciones($postulante);
    $version = versionesDe($enviada)[0];

    expect($fila['codigo'])->toBe($enviada->codigoVisible())
        ->and($fila['estado'])->toBe('enviada')
        ->and($fila['convocatoria']['codigo'])->toBe($convocatoria->codigo)
        ->and($fila['convocatoria']['estado_efectivo'])->toBe('en_postulacion')
        ->and($fila['convocatoria']['postulacion_cierre_en'])->toStartWith($convocatoria->postulacion_cierre_en->utc()->format('Y-m-d\TH:i:s'))
        ->and($fila['puesto'])->toBe('Asistente administrativo')
        ->and($fila['cambios_sin_enviar'])->toBeTrue()
        ->and($fila['sustentos_rechazados'])->toBe(1)
        ->and($fila['ultimo_envio_en'])->toStartWith($version->enviada_en->utc()->format('Y-m-d\TH:i:s'))
        ->and($fila['version_vigente'])->toBe(['numero' => 1, 'constancia_lista' => $version->constancia_clave !== null])
        ->and($filaBorrador['codigo'])->toBe($borrador->codigoVisible())
        ->and($filaBorrador['estado'])->toBe('borrador')
        ->and($filaBorrador['version_vigente'])->toBeNull()
        ->and($filaBorrador['ultimo_envio_en'])->toBeNull()
        ->and($filaBorrador['cambios_sin_enviar'])->toBeFalse()
        ->and($filaBorrador['sustentos_rechazados'])->toBe(0)
        ->and($filaRetirada['codigo'])->toBe($retirada->codigoVisible())
        ->and($filaRetirada['estado'])->toBe('retirada')
        ->and($filaRetirada['convocatoria']['estado_efectivo'])->toBe('cerrada')
        ->and($filaRetirada['version_vigente']['numero'])->toBe(1);
});

test('otro postulante no ve las postulaciones ni las abre por dirección directa', function () {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria] = postulacionEn(crearPostulante(), $municipalidad, 1, 'enviada');
    $otro = crearPostulante();

    expect(filasDeMisPostulaciones($otro))->toBe([]);

    app(MunicipalidadActual::class)->limpiar();
    test()->actingAs($otro->user)->get(rutaDePostulacion('constancias.show', $convocatoria, ['numero' => 1]))->assertNotFound();
});

test('una municipalidad suspendida o de baja sigue listada y sus enlaces responden', function (EstadoMunicipalidad $estado, string $columna) {
    $municipalidad = Municipalidad::factory()->create();
    $postulante = crearPostulante();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));
    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    $municipalidad->forceFill(['estado' => $estado, $columna => horaDeLaBd()])->save();

    $filas = filasDeMisPostulaciones($postulante);

    expect($filas)->toHaveCount(1)
        ->and($filas[0]['municipalidad']['estado'])->toBe($estado->value)
        ->and($filas[0]['version_vigente']['constancia_lista'])->toBeTrue();

    // Los enlaces de la fila se arman con el slug y la convocatoria (R-91).
    $ruta = [$filas[0]['municipalidad']['slug'], $filas[0]['convocatoria']['id']];

    app(MunicipalidadActual::class)->limpiar();
    test()->actingAs($postulante->user)->get(route('postulacion.show', $ruta))->assertOk();

    app(MunicipalidadActual::class)->limpiar();
    test()->actingAs($postulante->user)->get(route('postulacion.constancias.show', [...$ruta, 1]))->assertRedirect();
})->with([
    'suspendida' => [EstadoMunicipalidad::Suspendida, 'suspendida_en'],
    'de baja' => [EstadoMunicipalidad::DeBaja, 'dada_de_baja_en'],
]);

test('la lista no se guarda en caché y se lee del Primary', function () {
    $cabecera = (string) verMisPostulaciones(crearPostulante())->assertOk()->headers->get('Cache-Control');

    expect($cabecera)->toContain('no-store')->toContain('private')
        ->and(Route::getRoutes()->getByName('postulante.postulaciones.index')?->gatherMiddleware())
        ->toContain('sin.cache', 'leer.primary');
});

test('después del cierre el asistente entrega la versión vigente, no el borrador, con el estado de sus sustentos', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante(datos: ['dni' => '12345678']);
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));
    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    // Después del envío: la verificación rechaza su sustento, y hay una declaración y un archivo
    // nuevos que nunca se enviaron.
    [$requisito, $sustento] = enContextoGlobal(function () use ($convocatoria, $postulante): array {
        $actual = postulacionDe($postulante, $convocatoria);
        $requisito = $actual->puesto->requisitos()->firstOrFail();
        $sustento = $actual->sustentos()->firstOrFail();
        $sustento->forceFill(['estado' => EstadoSustento::Rechazado, 'motivo_rechazo' => 'El PDF tiene contraseña. Súbelo sin contraseña.'])->save();
        Sustento::factory()->de($actual)->paraRequisito($requisito)->verificado()->create(['nombre' => 'sin-enviar.pdf']);

        $borrador = $actual->borrador;
        $borrador['respuestas'][$requisito->id]['declaracion'] = 'Texto que no se envió.';
        Postulacion::query()->findOrFail($actual->id)->forceFill(['borrador' => $borrador, 'revision' => $actual->revision + 1])->save();

        return [$requisito, $sustento];
    });

    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));

    app(MunicipalidadActual::class)->limpiar();
    $props = propsDeInertia(test()->actingAs($postulante->user)->get(rutaDePostulacion('show', $convocatoria))->assertOk());
    $expediente = $props['expediente'];

    expect($expediente['numero'])->toBe(1)
        ->and($expediente['puesto'])->toBe('Asistente administrativo')
        ->and($expediente['identidad']['dni'])->toBe('12345678')
        ->and($expediente['constancia_lista'])->toBeTrue()
        ->and($expediente['requisitos'])->toHaveCount(1)
        ->and($expediente['requisitos'][0]['id'])->toBe($requisito->id)
        ->and($expediente['requisitos'][0]['declaracion'])->toBe('Cumplo este requisito.')
        ->and($expediente['requisitos'][0]['sustentos'])->toHaveCount(1)
        ->and($expediente['requisitos'][0]['sustentos'][0]['id'])->toBe($sustento->id)
        ->and($expediente['requisitos'][0]['sustentos'][0]['estado'])->toBe('rechazado')
        ->and($expediente['requisitos'][0]['sustentos'][0]['motivo'])->toBe('El PDF tiene contraseña. Súbelo sin contraseña.')
        ->and($expediente['aceptaciones'])->not->toBeEmpty()
        ->and(json_encode($expediente))->not->toContain('Texto que no se envió.')->not->toContain('sin-enviar.pdf');
});

test('sin ninguna versión enviada no hay expediente', function () {
    $postulante = crearPostulante();
    [$convocatoria] = postulacionEn($postulante, Municipalidad::factory()->create(), 1, 'borrador');

    app(MunicipalidadActual::class)->limpiar();
    $props = propsDeInertia(test()->actingAs($postulante->user)->get(rutaDePostulacion('show', $convocatoria))->assertOk());

    expect($props)->toHaveKey('expediente')
        ->and($props['expediente'])->toBeNull();
});

/**
 * Convocatoria en evaluación de una municipalidad nueva y su RRHH miembro del comité.
 *
 * @return array{0: Convocatoria, 1: User}
 */
function convocatoriaEnEvaluacionConRrhh(): array
{
    $convocatoria = convocatoriaEnEvaluacion(Municipalidad::factory()->create());

    return [$convocatoria, miembroDelPanel($convocatoria, Rol::Rrhh, CargoComite::Presidente)];
}

test('agrega el resumen de la última etapa publicada con su plazo de reclamos (FR-027)', function () {
    [$convocatoria, $rrhh] = convocatoriaEnEvaluacionConRrhh();
    [$acta, $apto] = dosEvaluadasConActa($convocatoria, $rrhh);

    expect(filasDeMisPostulaciones($apto)[0]['resultado'])->toBeNull();

    $publicacion = publicarCurricular($convocatoria, $rrhh, $acta);
    $fila = filasDeMisPostulaciones($apto)[0];

    expect($fila['resultado'])->toBe([
        'etapa' => 'curricular',
        'etapa_etiqueta' => 'Evaluación curricular',
        'resultado' => 'apta',
        'resultado_etiqueta' => 'Apto',
        'plazo_abierto' => false,
        'plazo_fin_en' => $publicacion->reclamos_fin_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
        'reclamo_pendiente' => false,
    ]);
});

test('el resumen sale de lo congelado: corregir una marca después de publicar no lo cambia', function () {
    [$convocatoria, $rrhh] = convocatoriaEnEvaluacionConRrhh();
    [$acta, $apto] = dosEvaluadasConActa($convocatoria, $rrhh);
    publicarCurricular($convocatoria, $rrhh, $acta);

    enContextoGlobal(fn () => Evaluacion::query()->update(['estado_curricular' => 'no_apta']));

    expect(filasDeMisPostulaciones($apto)[0]['resultado']['resultado'])->toBe('apta');
});
