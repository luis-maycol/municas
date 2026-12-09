<?php

use App\Enums\CargoComite;
use App\Enums\EstadoConvocatoria;
use App\Enums\Rol;
use App\Enums\TipoComunicado;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\CatalogoDeConvocatorias;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Convocatoria desierta (FR-036, R-110): sin postulaciones enviadas, o con la curricular publicada,
// su plazo y sus reclamos terminados y ningún apto en ningún puesto.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1, 1]);
    [$this->puesto, $this->otroPuesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
});

/**
 * @param  array<string, mixed>|null  $datos
 */
function declararDesiertaComo(User $usuario, Convocatoria $convocatoria, ?array $datos = null): TestResponse
{
    $url = rutaDeEvaluacion('desierta.store', $convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->post($url, $datos ?? ['motivo' => 'Ninguna postulación cumplió el perfil.', 'version' => convocatoriaFresca($convocatoria)->version]);
}

/**
 * Evalúa las postulaciones indicadas (`apta` o `noApta`), genera el acta curricular y la publica con
 * su plazo de reclamos ya vencido.
 *
 * @param  list<array{0: Puesto, 1: string}>  $postulaciones
 */
function curricularPublicadaYVencida(array $postulaciones): Publicacion
{
    foreach ($postulaciones as [$puesto, $estado]) {
        evaluarPostulacionComo(postulacionEnviadaEn($puesto), $estado);
    }

    generarActaComo(test()->rrhh, test()->convocatoria)->assertSessionHasNoErrors();
    $publicacion = publicarCurricular(test()->convocatoria, test()->rrhh, ultimaActaDe(test()->convocatoria));
    vencerElPlazoDe($publicacion);

    return $publicacion;
}

test('sin postulaciones enviadas, RRHH la declara desierta con motivo: comunicado de sistema, estado y auditoría', function () {
    $version = convocatoriaFresca($this->convocatoria)->version;

    declararDesiertaComo($this->rrhh, $this->convocatoria, ['motivo' => 'Nadie postuló al puesto.', 'version' => $version])->assertSessionHasNoErrors()->assertRedirect();

    $convocatoria = convocatoriaFresca($this->convocatoria);
    $comunicado = consultarSinAislamiento(fn (): Comunicado => Comunicado::query()->where('convocatoria_id', $this->convocatoria->id)->sole());
    [$auditoria] = auditoriasDe('convocatoria.desierta');

    expect($convocatoria->estado)->toBe(EstadoConvocatoria::Desierta)
        ->and($convocatoria->version)->toBe($version + 1)
        ->and($comunicado->tipo)->toBe(TipoComunicado::Desierta)
        ->and($comunicado->texto)->toContain('Nadie postuló al puesto.')
        ->and($comunicado->publicado_por)->toBe($this->rrhh->id)
        ->and($auditoria->detalle)->toMatchArray(['estado_anterior' => 'en_evaluacion', 'estado_nuevo' => 'desierta', 'comunicado_id' => $comunicado->id])
        ->and($auditoria->actor_id)->toBe($this->rrhh->id)
        ->and(json_encode($auditoria->detalle))->not->toContain('Nadie postuló');
});

test('con la curricular publicada, sus reclamos resueltos y ningún apto, la declara desierta', function () {
    curricularPublicadaYVencida([[$this->puesto, 'noApta'], [$this->otroPuesto, 'noApta']]);

    declararDesiertaComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::Desierta)
        ->and(consultarSinAislamiento(fn () => Comunicado::query()->where('tipo', TipoComunicado::Desierta)->count()))->toBe(1);
});

test('un puesto sin aptos con otros puestos que sí los tienen no permite declararla', function () {
    curricularPublicadaYVencida([[$this->puesto, 'noApta'], [$this->otroPuesto, 'apta']]);

    declararDesiertaComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('desierta');

    expect(session('errors')->first('desierta'))->toContain('aptas')
        ->and(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::EnEvaluacion)
        ->and(consultarSinAislamiento(fn () => Comunicado::query()->count()))->toBe(0);
});

test('con postulaciones enviadas y la curricular sin publicar, o con su plazo abierto, responde 422', function () {
    evaluarPostulacionComo(postulacionEnviadaEn($this->puesto), 'noApta');

    declararDesiertaComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('desierta');
    expect(session('errors')->first('desierta'))->toContain('Primero se publican los resultados de la evaluación curricular');

    generarActaComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();
    publicarCurricular($this->convocatoria, $this->rrhh, ultimaActaDe($this->convocatoria));

    declararDesiertaComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('desierta');
    expect(session('errors')->first('desierta'))->toContain('sigue abierto');
});

test('con un reclamo curricular presentado responde 422 hasta que se resuelve', function () {
    $publicacion = curricularPublicadaYVencida([[$this->puesto, 'noApta']]);
    $postulacion = consultarSinAislamiento(fn () => Postulacion::query()->where('convocatoria_id', $this->convocatoria->id)->firstOrFail());
    enContextoGlobal(fn () => Reclamo::factory()->deConvocatoria($this->convocatoria)->create(['publicacion_id' => $publicacion->id, 'postulacion_id' => $postulacion->id]));

    declararDesiertaComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('desierta');

    expect(session('errors')->first('desierta'))->toContain('1 reclamo sin resolver')
        ->and(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::EnEvaluacion);
});

test('el motivo es obligatorio y de hasta 1 000 caracteres; otra versión da 422', function () {
    $version = convocatoriaFresca($this->convocatoria)->version;

    declararDesiertaComo($this->rrhh, $this->convocatoria, ['version' => $version])->assertSessionHasErrors('motivo');
    declararDesiertaComo($this->rrhh, $this->convocatoria, ['motivo' => str_repeat('a', 1001), 'version' => $version])->assertSessionHasErrors('motivo');
    declararDesiertaComo($this->rrhh, $this->convocatoria, ['motivo' => 'Motivo.', 'version' => $version + 3])->assertSessionHasErrors('version');

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::EnEvaluacion);

    declararDesiertaComo($this->rrhh, $this->convocatoria, ['motivo' => str_repeat('a', 1000), 'version' => $version])->assertSessionHasNoErrors();

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::Desierta);
});

test('antes del cierre de la postulación no se declara desierta', function () {
    $ahora = horaDeLaBd();
    moverCronograma($this->convocatoria, [
        'postulacion_cierre_en' => $ahora->addDay(),
        'curricular_inicio_en' => $ahora->addDays(2),
        'curricular_fin_en' => $ahora->addDays(3),
        'resultados_curriculares_en' => $ahora->addDays(4),
        'reclamos_inicio_en' => $ahora->addDays(4),
        'reclamos_fin_en' => $ahora->addDays(5),
        'absolucion_inicio_en' => $ahora->addDays(5),
        'absolucion_fin_en' => $ahora->addDays(6),
        'entrevista_inicio_en' => $ahora->addDays(7),
        'entrevista_fin_en' => $ahora->addDays(8),
        'resultados_finales_en' => $ahora->addDays(9),
    ]);
    enContextoGlobal(fn () => Convocatoria::query()->whereKey($this->convocatoria->id)->update(['estado' => EstadoConvocatoria::EnPostulacion]));

    declararDesiertaComo($this->rrhh, $this->convocatoria)->assertSessionHasErrors('desierta');
});

test('solo RRHH la declara, y se invalida el catálogo del portal', function () {
    $postulante = crearPostulante();

    declararDesiertaComo($this->vocal, $this->convocatoria)->assertForbidden();
    declararDesiertaComo($postulante->user, $this->convocatoria)->assertForbidden();

    expect(convocatoriaFresca($this->convocatoria)->estado)->toBe(EstadoConvocatoria::EnEvaluacion);

    $this->partialMock(CatalogoDeConvocatorias::class, function ($catalogo): void {
        $catalogo->shouldReceive('invalidarConvocatoria')->once();
    });

    declararDesiertaComo($this->rrhh, $this->convocatoria)->assertSessionHasNoErrors();
});

test('el panel indica si se puede declarar desierta y por qué no', function () {
    $sinEnviadas = propsDeInertia(verEvaluacionComo($this->rrhh, 'evaluacion.index', $this->convocatoria));

    expect($sinEnviadas['puede_declarar_desierta'])->toBeTrue()
        ->and($sinEnviadas['motivo_desierta'])->toBeNull();
});

test('el panel no deja declarar desierta a quien no es RRHH ni con postulaciones aptas', function () {
    evaluarPostulacionComo(postulacionEnviadaEn($this->puesto), 'apta');

    $conAptas = propsDeInertia(verEvaluacionComo($this->rrhh, 'evaluacion.index', $this->convocatoria));
    $delComite = propsDeInertia(verEvaluacionComo($this->vocal, 'evaluacion.index', $this->convocatoria));

    expect($conAptas['puede_declarar_desierta'])->toBeFalse()
        ->and($conAptas['motivo_desierta'])->toContain('Primero se publican')
        ->and($delComite['puede_declarar_desierta'])->toBeFalse();
});
