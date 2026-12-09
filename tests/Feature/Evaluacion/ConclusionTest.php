<?php

use App\Enums\CargoComite;
use App\Enums\EstadoConvocatoria;
use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\CatalogoDeConvocatorias;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Conclusión de la convocatoria (FR-035, R-110): con los finales publicados, el plazo vencido (hora
// de la BD) y sin reclamos por resolver, queda finalizada si hay ganador y desierta si no.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1]);
    [$this->puesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    abrirLosFinales($this->convocatoria);
});

/**
 * @param  array<string, mixed>|null  $datos
 */
function concluirComo(User $usuario, Convocatoria $convocatoria, ?array $datos = null): TestResponse
{
    $url = rutaDeEvaluacion('conclusion.store', $convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->post($url, $datos ?? ['version' => convocatoriaFresca($convocatoria)->version]);
}

/**
 * Publica los finales de una postulación con ganador y deja vencido su plazo.
 */
function finalesPublicadosYVencidos(): Publicacion
{
    evaluarConEntrevista(postulacionEnviadaEn(test()->puesto), 4500);
    $publicacion = publicarLosFinales(test()->convocatoria, test()->rrhh);
    vencerElPlazoDe($publicacion);

    return $publicacion;
}

test('con los finales publicados, el plazo vencido y sin reclamos pendientes, queda finalizada si hay un ganador', function () {
    finalesPublicadosYVencidos();
    $version = convocatoriaFresca($this->convocatoria)->version;

    concluirComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors()->assertRedirect();

    $convocatoria = convocatoriaFresca($this->convocatoria);

    expect($convocatoria->estado)->toBe(EstadoConvocatoria::Finalizada)
        ->and($convocatoria->version)->toBe($version + 1);

    [$auditoria] = auditoriasDe('convocatoria.concluida');

    expect($auditoria->detalle)->toMatchArray(['estado_anterior' => 'en_evaluacion', 'estado_nuevo' => 'finalizada', 'ganadores' => 1])
        ->and($auditoria->actor_id)->toBe($this->rrhh->id);
});

test('queda desierta si ningún puesto tiene ganador', function () {
    evaluarConEntrevista(postulacionEnviadaEn($this->puesto), 2000);
    vencerElPlazoDe(publicarLosFinales($this->convocatoria, $this->rrhh));

    concluirComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::Desierta);
});

test('con el plazo de finales abierto responde 422 con el motivo y no cambia el estado', function () {
    evaluarConEntrevista(postulacionEnviadaEn($this->puesto), 4500);
    publicarLosFinales($this->convocatoria, $this->rrhh);

    concluirComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('concluir');

    expect(session('errors')->first('concluir'))->toContain('sigue abierto')
        ->and(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::EnEvaluacion);
});

test('sin finales publicados o con un reclamo presentado responde 422', function () {
    $postulacion = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($postulacion, 4500);

    concluirComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('concluir');
    expect(session('errors')->first('concluir'))->toContain('Primero se publican los resultados finales');

    $publicacion = publicarLosFinales($this->convocatoria, $this->rrhh);
    vencerElPlazoDe($publicacion);
    $reclamo = enContextoGlobal(fn (): Reclamo => Reclamo::factory()->deConvocatoria($this->convocatoria)->create(['publicacion_id' => $publicacion->id, 'postulacion_id' => $postulacion->id]));

    concluirComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('concluir');

    expect(session('errors')->first('concluir'))->toContain('1 reclamo sin resolver')
        ->and(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::EnEvaluacion);

    enContextoGlobal(fn () => Reclamo::query()->whereKey($reclamo->id)->update(['estado' => 'infundado', 'respuesta' => 'Se mantiene.', 'resuelto_por' => $this->vocal->id, 'resuelto_en' => horaDeLaBd()->format('Y-m-d H:i:s.u')]));

    concluirComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::Finalizada);
});

test('una corrección sin publicar bloquea la conclusión: los resultados actuales ya no son los publicados', function () {
    finalesPublicadosYVencidos();
    enContextoGlobal(fn () => Evaluacion::query()->update(['entrevista_experiencia' => 1000]));

    concluirComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('concluir');

    expect(session('errors')->first('concluir'))->toContain('correcciones sin publicar');
});

test('usa un UPDATE condicional de estado y versión: otra versión da 422 y no cambia nada', function () {
    finalesPublicadosYVencidos();
    $version = convocatoriaFresca($this->convocatoria)->version;

    concluirComo($this->rrhh, $this->convocatoria, ['version' => $version + 5])->assertSessionHasErrors('version');
    concluirComo($this->rrhh, $this->convocatoria, [])->assertSessionHasErrors('version');

    expect(convocatoriaFresca($this->convocatoria))->estado->toBe(EstadoConvocatoria::EnEvaluacion)->version->toBe($version);

    concluirComo($this->rrhh, $this->convocatoria, ['version' => $version])->assertSessionHasNoErrors();
    concluirComo($this->rrhh, $this->convocatoria, ['version' => $version + 1])->assertSessionHasErrors('concluir');

    expect(convocatoriaFresca($this->convocatoria)->version)->toBe($version + 1);
});

test('invalida el catálogo del portal, y solo RRHH concluye', function () {
    $postulante = crearPostulante();
    finalesPublicadosYVencidos();

    concluirComo($this->vocal, $this->convocatoria)->assertForbidden();
    concluirComo($postulante->user, $this->convocatoria)->assertForbidden();

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::EnEvaluacion);

    $this->partialMock(CatalogoDeConvocatorias::class, function ($catalogo): void {
        $catalogo->shouldReceive('invalidarConvocatoria')->once();
    });

    concluirComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();
});

test('el panel indica si se puede concluir y por qué no', function () {
    evaluarConEntrevista(postulacionEnviadaEn($this->puesto), 4500);
    $publicacion = publicarLosFinales($this->convocatoria, $this->rrhh);

    $abierto = propsDeInertia(verEvaluacionComo($this->rrhh, 'evaluacion.index', $this->convocatoria));

    expect($abierto['puede_concluir'])->toBeFalse()
        ->and($abierto['motivo_conclusion'])->toContain('sigue abierto');

    vencerElPlazoDe($publicacion);
    $vencido = propsDeInertia(verEvaluacionComo($this->rrhh, 'evaluacion.index', $this->convocatoria));
    $delComite = propsDeInertia(verEvaluacionComo($this->vocal, 'evaluacion.index', $this->convocatoria));

    expect($vencido['puede_concluir'])->toBeTrue()
        ->and($vencido['convocatoria']['version'])->toBe(convocatoriaFresca($this->convocatoria)->version)
        ->and($delComite['puede_concluir'])->toBeFalse();
});
