<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\Postulante;
use App\Models\Publicacion;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Resultados del postulante (FR-027, R-111): solo lee lo publicado; antes de publicar dice «En
// evaluación». El plazo se fija respecto de `SELECT CURRENT_TIMESTAMP(6)`.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->puesto = puestosDeLaConvocatoria($this->convocatoria)[0];
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
});

/**
 * Pide la página de resultados como ese postulante.
 */
function verMisResultados(Postulante $postulante, $convocatoria = null): TestResponse
{
    $convocatoria ??= test()->convocatoria;
    $url = rutaDePostulacion('resultados.show', $convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($postulante->user)->get($url);
}

test('antes de publicar solo dice «En evaluación» y nunca se leen las tablas de evaluación', function () {
    [, $apto] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    app(MunicipalidadActual::class)->limpiar();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $props = propsDeInertia(verMisResultados($apto));
    $consultas = collect(DB::getQueryLog())->pluck('query')->implode("\n");
    DB::disableQueryLog();

    expect($props['etapas'])->toBe([
        ['etapa' => 'curricular', 'etiqueta' => 'Evaluación curricular', 'publicada' => false],
        ['etapa' => 'finales', 'etiqueta' => 'Resultados finales', 'publicada' => false],
    ])
        ->and($props['codigo'])->toBeString()
        ->and($props['hora_servidor'])->toBeString()
        ->and($consultas)->not->toContain('`evaluaciones`')
        ->and($consultas)->not->toContain('`marcas_requisito`');
});

test('publicada la curricular, el dueño ve su resultado, el detalle por requisito y el plazo de reclamos en UTC', function () {
    [$acta, $apto, $noApto] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    $publicacion = publicarCurricular($this->convocatoria, $this->rrhh, $acta);

    $etapa = propsDeInertia(verMisResultados($apto))['etapas'][0];

    expect($etapa['publicada'])->toBeTrue()
        ->and($etapa['resultado'])->toBe('apta')
        ->and($etapa['resultado_etiqueta'])->toBe('Apto')
        ->and($etapa['publicacion'])->toBe(['numero' => 1, 'publicada_en' => $publicacion->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z'), 'actualizada' => false])
        ->and($etapa['plazo']['fin'])->toBe($publicacion->reclamos_fin_en->utc()->format('Y-m-d\TH:i:s.u\Z'))
        ->and($etapa['plazo']['abierto'])->toBeFalse()
        ->and($etapa['puede_reclamar'])->toBeTrue()
        ->and(collect($etapa['detalle']['requisitos'])->pluck('cumple')->all())->toBe([true, true]);

    $etapaNoApto = propsDeInertia(verMisResultados($noApto))['etapas'][0];
    $incumplido = collect($etapaNoApto['detalle']['requisitos'])->firstWhere('cumple', false);

    expect($etapaNoApto['resultado'])->toBe('no_apta')
        ->and($etapaNoApto['resultado_etiqueta'])->toBe('No apto')
        ->and($incumplido['observacion'])->toBe('No acredita el requisito.');
});

test('el plazo figura abierto solo dentro de [inicio, fin) según la hora de la BD', function () {
    [$acta, $apto] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    $publicacion = publicarCurricular($this->convocatoria, $this->rrhh, $acta);
    $ahora = horaDeLaBd();

    $fijar = fn ($inicio, $fin) => enContextoGlobal(fn () => Publicacion::query()->whereKey($publicacion->id)->update([
        'reclamos_inicio_en' => $inicio->format('Y-m-d H:i:s.u'),
        'reclamos_fin_en' => $fin->format('Y-m-d H:i:s.u'),
    ]));

    $fijar($ahora->subHour(), $ahora->addHour());
    expect(propsDeInertia(verMisResultados($apto))['etapas'][0]['plazo']['abierto'])->toBeTrue();

    $fijar($ahora->subHours(2), $ahora->subSecond());
    expect(propsDeInertia(verMisResultados($apto))['etapas'][0]['plazo']['abierto'])->toBeFalse();
});

test('otro postulante, sin postulación en la convocatoria, recibe 404', function () {
    [$acta] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    publicarCurricular($this->convocatoria, $this->rrhh, $acta);
    $ajeno = crearPostulante();

    verMisResultados($ajeno)->assertNotFound();
});
