<?php

use App\Enums\EstadoMunicipalidad;
use App\Enums\EstadoPostulacion;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Puesto;
use App\Models\Sustento;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T422: GuardarBorrador::puesto() y la ruta postulacion.puesto.update (T421),
// RetirarPostulacion con la ruta postulacion.retiro.store y las auditorías postulacion.corregida y
// postulacion.reenviada de ConfirmarPostulacion (T422) (FR-008, FR-008a, FR-010, FR-010a, FR-035,
// R-85). La hora se fija respecto de `SELECT CURRENT_TIMESTAMP(6)`, nunca con travelTo().

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Convocatoria con dos puestos y la postulación del postulante ya enviada (versión 1) al primero.
 *
 * @return array{0: Municipalidad, 1: Convocatoria, 2: Postulante, 3: Postulacion, 4: Puesto, 5: Puesto}
 */
function postulacionEnviadaConDosPuestos(): array
{
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad, null, [], ['Asistente administrativo', 'Técnico de archivo']);
    $primero = puestoDe($convocatoria);
    $segundo = puestoDe($convocatoria, 1);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, $primero);

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();

    return [$municipalidad, $convocatoria, $postulante, postulacionDe($postulante, $convocatoria), $primero, $segundo];
}

/**
 * Cambia la declaración de un requisito del puesto del borrador, como el paso «Expediente».
 */
function editarUnaRespuesta(Postulante $postulante, Convocatoria $convocatoria, Postulacion $postulacion, string $texto = 'Texto corregido.'): TestResponse
{
    $requisito = enContextoGlobal(fn () => $postulacion->puesto->requisitos()->orderBy('id')->firstOrFail());

    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->patch(
        rutaDePostulacion('requisitos.update', $convocatoria, ['requisito' => $requisito->id]),
        ['declaracion' => $texto, 'formaciones' => [], 'experiencias' => [], 'revision' => $postulacion->revision],
    );
}

/**
 * Pide cambiar el puesto del borrador (FR-008a).
 *
 * @param  array<string, mixed>  $datos
 */
function cambiarElPuesto(Postulante $postulante, Convocatoria $convocatoria, Postulacion $postulacion, int $puestoId, array $datos = []): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->patch(rutaDePostulacion('puesto.update', $convocatoria), [
        'puesto_id' => $puestoId,
        'revision' => $postulacion->revision,
        ...$datos,
    ]);
}

/**
 * Retira la postulación con la confirmación del diálogo (FR-010).
 *
 * @param  array<string, mixed>  $datos
 */
function retirarLaPostulacion(Postulante $postulante, Convocatoria $convocatoria, array $datos = []): TestResponse
{
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->post(rutaDePostulacion('retiro.store', $convocatoria), ['confirmacion' => true, ...$datos]);
}

/**
 * Deja listo el borrador para el puesto nuevo: una declaración en cada requisito y un sustento
 * verificado en cada uno que lo exige, como si el postulante ya hubiera rehecho su ficha.
 */
function rehacerLaFichaPara(Postulacion $postulacion, Puesto $puesto): void
{
    enContextoGlobal(function () use ($postulacion, $puesto): void {
        $respuestas = [];

        foreach ($puesto->requisitos()->get() as $requisito) {
            $respuestas[$requisito->id] = ['declaracion' => 'Cumplo este requisito.', 'formaciones' => [], 'experiencias' => []];
            Sustento::factory()->de($postulacion)->paraRequisito($requisito)->verificado()->create();
        }

        $actual = Postulacion::query()->findOrFail($postulacion->id);
        $actual->forceFill(['borrador' => [...$actual->borrador, 'respuestas' => $respuestas]])->save();
    });
}

/**
 * La convocatoria ya cerró según la hora de la BD.
 */
function cerrarLaConvocatoria(Convocatoria $convocatoria): void
{
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($convocatoria->id)->update(['postulacion_cierre_en' => horaDeLaBd()->subMicrosecond()]));
}

test('editar después del envío mantiene vigente la versión 1 y marca cambios sin enviar', function () {
    [, $convocatoria, $postulante, $enviada] = postulacionEnviadaConDosPuestos();

    editarUnaRespuesta($postulante, $convocatoria, $enviada)->assertSessionHasNoErrors();

    $editada = postulacionDe($postulante, $convocatoria);

    expect($editada->estado)->toBe(EstadoPostulacion::Enviada)
        ->and($editada->revision)->toBe($enviada->revision + 1)
        ->and($editada->revision_enviada)->toBe($enviada->revision)
        ->and($editada->tieneCambiosSinEnviar())->toBeTrue()
        ->and($editada->version_vigente_id)->toBe($enviada->version_vigente_id)
        ->and(versionesDe($editada))->toHaveCount(1);
});

test('reenviar crea la versión 2 con el mismo código y la constancia de la versión 1 no cambia', function () {
    [, $convocatoria, $postulante, $enviada] = postulacionEnviadaConDosPuestos();
    $primera = versionesDe($enviada)[0];

    editarUnaRespuesta($postulante, $convocatoria, $enviada)->assertSessionHasNoErrors();
    $editada = postulacionDe($postulante, $convocatoria);

    enviarPostulacion($postulante, $convocatoria, $editada->revision)
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'confirmacion']));

    $reenviada = postulacionDe($postulante, $convocatoria);
    [$antes, $despues] = versionesDe($reenviada);

    expect($reenviada->codigo)->toBe($enviada->codigo)
        ->and($despues->numero)->toBe(2)
        ->and($despues->revision)->toBe($editada->revision)
        ->and($reenviada->version_vigente_id)->toBe($despues->id)
        ->and($reenviada->ultima_version)->toBe(2)
        ->and($reenviada->tieneCambiosSinEnviar())->toBeFalse()
        ->and($antes->huella_expediente)->toBe($primera->huella_expediente)
        ->and($antes->sello)->toBe($primera->sello)
        ->and($antes->constancia_clave)->toBe($primera->constancia_clave)
        ->and($antes->enviada_en->equalTo($primera->enviada_en))->toBeTrue();

    $corregidas = auditoriasDe('postulacion.corregida');

    expect($corregidas)->toHaveCount(1)
        ->and(conClavesOrdenadas($corregidas[0]->detalle))->toBe(conClavesOrdenadas([
            'codigo' => $enviada->codigo,
            'numero_anterior' => 1,
            'numero_nuevo' => 2,
        ]))
        ->and(auditoriasDe('postulacion.enviada'))->toHaveCount(1)
        ->and(auditoriasDe('postulacion.reenviada'))->toBe([]);
});

test('un reenvío después del cierre se rechaza y la versión 2 sigue vigente', function () {
    [, $convocatoria, $postulante, $enviada] = postulacionEnviadaConDosPuestos();

    editarUnaRespuesta($postulante, $convocatoria, $enviada)->assertSessionHasNoErrors();
    enviarPostulacion($postulante, $convocatoria, postulacionDe($postulante, $convocatoria)->revision)->assertSessionHasNoErrors();
    $segunda = versionesDe($enviada)[1];

    editarUnaRespuesta($postulante, $convocatoria, postulacionDe($postulante, $convocatoria), 'Otro texto.')->assertSessionHasNoErrors();
    $conCambios = postulacionDe($postulante, $convocatoria);
    cerrarLaConvocatoria($convocatoria);

    enviarPostulacion($postulante, $convocatoria, $conCambios->revision)->assertSessionHasErrors('plazo');

    $actual = postulacionDe($postulante, $convocatoria);

    expect(versionesDe($actual))->toHaveCount(2)
        ->and($actual->version_vigente_id)->toBe($segunda->id)
        ->and($actual->estado)->toBe(EstadoPostulacion::Enviada)
        ->and(auditoriasDe('postulacion.rechazada_por_plazo'))->toHaveCount(1);
});

test('cambiar de puesto descarta las respuestas y desvincula los sustentos de requisitos', function () {
    [, $convocatoria, $postulante, $enviada, $primero, $segundo] = postulacionEnviadaConDosPuestos();
    $sustentosAntes = enContextoGlobal(fn () => $enviada->sustentosVinculados()->pluck('id')->all());

    cambiarElPuesto($postulante, $convocatoria, $enviada, $segundo->id)
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'datos']));

    $actual = postulacionDe($postulante, $convocatoria);
    $desvinculados = consultarSinAislamiento(fn () => Sustento::query()->whereIn('id', $sustentosAntes)->whereNotNull('desvinculado_en')->count());

    expect($sustentosAntes)->not->toBe([])
        ->and($actual->puesto_id)->toBe($segundo->id)
        ->and($actual->puesto_vigente_id)->toBe($primero->id)
        ->and($actual->borrador['respuestas'])->toBe([])
        ->and($actual->borrador['declaraciones'])->toBe($enviada->borrador['declaraciones'])
        ->and($actual->revision)->toBe($enviada->revision + 1)
        ->and($actual->tieneCambiosSinEnviar())->toBeTrue()
        ->and($desvinculados)->toBe(count($sustentosAntes))
        ->and(versionesDe($actual))->toHaveCount(1);
});

test('la versión nueva lleva el puesto nuevo y la auditoría guarda el anterior y el nuevo', function () {
    [, $convocatoria, $postulante, $enviada, $primero, $segundo] = postulacionEnviadaConDosPuestos();
    $primera = versionesDe($enviada)[0];

    cambiarElPuesto($postulante, $convocatoria, $enviada, $segundo->id)->assertSessionHasNoErrors();
    $cambiada = postulacionDe($postulante, $convocatoria);

    enviarPostulacion($postulante, $convocatoria, $cambiada->revision)->assertSessionHasErrors('completitud');
    expect(versionesDe($cambiada))->toHaveCount(1);

    rehacerLaFichaPara($cambiada, $segundo);
    enviarPostulacion($postulante, $convocatoria, $cambiada->revision)->assertSessionHasNoErrors();

    $reenviada = postulacionDe($postulante, $convocatoria);
    [$antes, $despues] = versionesDe($reenviada);
    $corregidas = auditoriasDe('postulacion.corregida');

    expect($despues->puesto_id)->toBe($segundo->id)
        ->and($reenviada->puesto_vigente_id)->toBe($segundo->id)
        ->and($antes->puesto_id)->toBe($primero->id)
        ->and($antes->huella_expediente)->toBe($primera->huella_expediente)
        ->and($corregidas)->toHaveCount(1)
        ->and(conClavesOrdenadas($corregidas[0]->detalle))->toBe(conClavesOrdenadas([
            'codigo' => $enviada->codigo,
            'numero_anterior' => 1,
            'numero_nuevo' => 2,
            'puesto_anterior_id' => $primero->id,
            'puesto_nuevo_id' => $segundo->id,
        ]));
});

test('cambiar al puesto que ya tiene no toca el borrador y uno de otra convocatoria responde 422', function () {
    [$municipalidad, $convocatoria, $postulante, $enviada, $primero] = postulacionEnviadaConDosPuestos();
    $ajeno = puestoDe(convocatoriaAbierta($municipalidad));

    cambiarElPuesto($postulante, $convocatoria, $enviada, $primero->id)->assertSessionHasNoErrors();
    cambiarElPuesto($postulante, $convocatoria, $enviada, $ajeno->id)->assertSessionHasErrors('puesto_id');

    $actual = postulacionDe($postulante, $convocatoria);

    expect($actual->revision)->toBe($enviada->revision)
        ->and($actual->puesto_id)->toBe($primero->id)
        ->and($actual->borrador['respuestas'])->toBe($enviada->borrador['respuestas']);
});

test('cambiar de puesto con una revisión vieja responde 422 en revisión', function () {
    [, $convocatoria, $postulante, $enviada, , $segundo] = postulacionEnviadaConDosPuestos();

    cambiarElPuesto($postulante, $convocatoria, $enviada, $segundo->id, ['revision' => $enviada->revision - 1])->assertSessionHasErrors('revision');

    expect(postulacionDe($postulante, $convocatoria)->puesto_id)->not->toBe($segundo->id);
});

test('retirar deja la postulación retirada, la audita y la verificación pública lo indica', function () {
    [$municipalidad, $convocatoria, $postulante, $enviada] = postulacionEnviadaConDosPuestos();

    retirarLaPostulacion($postulante, $convocatoria)->assertSessionHasNoErrors();

    $retirada = postulacionDe($postulante, $convocatoria);
    $retiros = auditoriasDe('postulacion.retirada');
    app(MunicipalidadActual::class)->limpiar();
    $publica = propsDeInertia($this->get(route('portal.constancias.show', [$municipalidad->slug, $enviada->codigo])));

    expect($retirada->estado)->toBe(EstadoPostulacion::Retirada)
        ->and($retirada->retirada_en)->not->toBeNull()
        ->and($retirada->revision)->toBe($enviada->revision + 1)
        ->and($retirada->tieneCambiosSinEnviar())->toBeFalse()
        ->and($retirada->version_vigente_id)->toBe($enviada->version_vigente_id)
        ->and($retiros)->toHaveCount(1)
        ->and(conClavesOrdenadas($retiros[0]->detalle))->toBe(conClavesOrdenadas(['codigo' => $enviada->codigo, 'numero' => 1]))
        ->and($publica['versiones'][0]['estado'])->toBe('retirada')
        ->and(consultarSinAislamiento(fn () => Postulacion::query()->where('estado', EstadoPostulacion::Enviada)->count()))->toBe(0);
});

test('retirar exige la confirmación y solo una postulación enviada', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();
    borradorCompletoDe($postulante, puestoDe($convocatoria));

    retirarLaPostulacion($postulante, $convocatoria)->assertSessionHasErrors('estado');
    expect(postulacionDe($postulante, $convocatoria)->estado)->toBe(EstadoPostulacion::Borrador);

    [, $otra, $otro] = postulacionEnviadaConDosPuestos();

    retirarLaPostulacion($otro, $otra, ['confirmacion' => false])->assertSessionHasErrors('confirmacion');
    retirarLaPostulacion($otro, $otra, ['confirmacion' => null])->assertSessionHasErrors('confirmacion');

    expect(postulacionDe($otro, $otra)->estado)->toBe(EstadoPostulacion::Enviada)
        ->and(auditoriasDe('postulacion.retirada'))->toBe([]);
});

test('reenviar tras el retiro sin editar nada deja la versión 3 enviada y se audita', function () {
    [, $convocatoria, $postulante, $enviada] = postulacionEnviadaConDosPuestos();

    editarUnaRespuesta($postulante, $convocatoria, $enviada)->assertSessionHasNoErrors();
    enviarPostulacion($postulante, $convocatoria, postulacionDe($postulante, $convocatoria)->revision)->assertSessionHasNoErrors();
    retirarLaPostulacion($postulante, $convocatoria)->assertSessionHasNoErrors();
    $retirada = postulacionDe($postulante, $convocatoria);

    enviarPostulacion($postulante, $convocatoria, $retirada->revision)
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'confirmacion']));

    $actual = postulacionDe($postulante, $convocatoria);
    $reenvios = auditoriasDe('postulacion.reenviada');

    expect($actual->estado)->toBe(EstadoPostulacion::Enviada)
        ->and($actual->retirada_en)->toBeNull()
        ->and($actual->codigo)->toBe($enviada->codigo)
        ->and($actual->ultima_version)->toBe(3)
        ->and(versionesDe($actual))->toHaveCount(3)
        ->and($reenvios)->toHaveCount(1)
        ->and(conClavesOrdenadas($reenvios[0]->detalle))->toBe(conClavesOrdenadas([
            'codigo' => $enviada->codigo,
            'numero_anterior' => 2,
            'numero_nuevo' => 3,
        ]))
        ->and(auditoriasDe('postulacion.corregida'))->toHaveCount(1)
        ->and(auditoriasDe('postulacion.enviada'))->toHaveCount(1);
});

test('reenviar tras el retiro con otro puesto audita el puesto anterior y el nuevo', function () {
    [, $convocatoria, $postulante, $enviada, $primero, $segundo] = postulacionEnviadaConDosPuestos();

    retirarLaPostulacion($postulante, $convocatoria)->assertSessionHasNoErrors();
    cambiarElPuesto($postulante, $convocatoria, postulacionDe($postulante, $convocatoria), $segundo->id)->assertSessionHasNoErrors();
    $conPuestoNuevo = postulacionDe($postulante, $convocatoria);
    rehacerLaFichaPara($conPuestoNuevo, $segundo);

    enviarPostulacion($postulante, $convocatoria, $conPuestoNuevo->revision)->assertSessionHasNoErrors();

    $actual = postulacionDe($postulante, $convocatoria);
    $reenvios = auditoriasDe('postulacion.reenviada');

    expect($actual->estado)->toBe(EstadoPostulacion::Enviada)
        ->and($actual->puesto_vigente_id)->toBe($segundo->id)
        ->and($reenvios)->toHaveCount(1)
        ->and(conClavesOrdenadas($reenvios[0]->detalle))->toBe(conClavesOrdenadas([
            'codigo' => $enviada->codigo,
            'numero_anterior' => 1,
            'numero_nuevo' => 2,
            'puesto_anterior_id' => $primero->id,
            'puesto_nuevo_id' => $segundo->id,
        ]))
        ->and(auditoriasDe('postulacion.corregida'))->toBe([]);
});

test('después del cierre el retiro, la edición del borrador y el cambio de puesto se rechazan', function () {
    [, $convocatoria, $postulante, $enviada, , $segundo] = postulacionEnviadaConDosPuestos();
    cerrarLaConvocatoria($convocatoria);

    retirarLaPostulacion($postulante, $convocatoria)->assertSessionHasErrors('plazo');
    editarUnaRespuesta($postulante, $convocatoria, $enviada)->assertSessionHasErrors('plazo');
    cambiarElPuesto($postulante, $convocatoria, $enviada, $segundo->id)->assertSessionHasErrors('plazo');

    $actual = postulacionDe($postulante, $convocatoria);

    expect($actual->estado)->toBe(EstadoPostulacion::Enviada)
        ->and($actual->revision)->toBe($enviada->revision)
        ->and($actual->retirada_en)->toBeNull()
        ->and($actual->puesto_id)->toBe($enviada->puesto_id)
        ->and(auditoriasDe('postulacion.retirada'))->toBe([]);
});

test('con la municipalidad suspendida el retiro se permite y el envío se rechaza', function () {
    [$municipalidad, $convocatoria, $postulante, $enviada] = postulacionEnviadaConDosPuestos();

    editarUnaRespuesta($postulante, $convocatoria, $enviada)->assertSessionHasNoErrors();
    $editada = postulacionDe($postulante, $convocatoria);
    $municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida, 'suspendida_en' => horaDeLaBd()])->save();

    enviarPostulacion($postulante, $convocatoria, $editada->revision)
        ->assertSessionHasErrors(['plazo' => 'La municipalidad está suspendida y no recibe postulaciones por ahora.']);
    retirarLaPostulacion($postulante, $convocatoria)->assertSessionHasNoErrors();

    $actual = postulacionDe($postulante, $convocatoria);

    expect($actual->estado)->toBe(EstadoPostulacion::Retirada)
        ->and(versionesDe($actual))->toHaveCount(1)
        ->and(auditoriasDe('postulacion.retirada'))->toHaveCount(1);
});
