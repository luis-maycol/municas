<?php

use App\Enums\CargoComite;
use App\Enums\EstadoMunicipalidad;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\ResultadoPublicado;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;

// Resolución de reclamos (FR-031, FR-041, R-109): solo el comité vigente, una sola vez, con la hora
// de la BD y la respuesta obligatoria.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    [$acta, $this->apto, $this->noApto] = dosEvaluadasConActa($this->convocatoria, $this->rrhh);
    $this->publicacion = publicarCurricular($this->convocatoria, $this->rrhh, $acta);
    abrirElPlazoDeReclamos($this->publicacion);
    presentarReclamoComo($this->noApto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();
    $this->reclamo = reclamoDe($this->publicacion, $this->noApto);
});

test('un miembro vigente resuelve como fundado o infundado con su respuesta, y resuelto_en sale de la BD', function () {
    $antes = horaDeLaBd();
    resolverReclamoComo($this->vocal, $this->convocatoria, $this->reclamo)->assertSessionHasNoErrors();
    $despues = horaDeLaBd();
    $resuelto = reclamoDe($this->publicacion, $this->noApto);

    expect($resuelto->estado->value)->toBe('fundado')
        ->and($resuelto->respuesta)->toContain('corresponde corregir')
        ->and($resuelto->resuelto_por)->toBe($this->vocal->id)
        ->and($resuelto->resuelto_en->between($antes->subSecond(), $despues->addSecond()))->toBeTrue();

    presentarReclamoComo($this->apto, $this->convocatoria, $this->publicacion)->assertSessionHasNoErrors();
    $otro = reclamoDe($this->publicacion, $this->apto);
    resolverReclamoComo($this->rrhh, $this->convocatoria, $otro, ['estado' => 'infundado', 'respuesta' => 'La marca se mantiene.'])->assertSessionHasNoErrors();

    expect(reclamoDe($this->publicacion, $this->apto)->estado->value)->toBe('infundado');
});

test('una segunda resolución da 422 y no cambia la primera', function () {
    resolverReclamoComo($this->vocal, $this->convocatoria, $this->reclamo)->assertSessionHasNoErrors();
    resolverReclamoComo($this->rrhh, $this->convocatoria, $this->reclamo, ['estado' => 'infundado', 'respuesta' => 'Otra respuesta.'])->assertSessionHasErrors('estado');

    $resuelto = reclamoDe($this->publicacion, $this->noApto);

    expect(session('errors')->first('estado'))->toBe('Este reclamo ya se resolvió.')
        ->and($resuelto->estado->value)->toBe('fundado')
        ->and($resuelto->resuelto_por)->toBe($this->vocal->id);
});

test('la respuesta es obligatoria y no pasa de 3 000 caracteres; el estado debe ser fundado o infundado', function () {
    resolverReclamoComo($this->vocal, $this->convocatoria, $this->reclamo, ['respuesta' => ''])->assertSessionHasErrors('respuesta');
    resolverReclamoComo($this->vocal, $this->convocatoria, $this->reclamo, ['respuesta' => str_repeat('a', 3001)])->assertSessionHasErrors('respuesta');
    resolverReclamoComo($this->vocal, $this->convocatoria, $this->reclamo, ['estado' => 'presentado'])->assertSessionHasErrors('estado');

    expect(reclamoDe($this->publicacion, $this->noApto)->estado->value)->toBe('presentado');
});

test('el postulante ve la resolución y la respuesta en sus resultados', function () {
    resolverReclamoComo($this->vocal, $this->convocatoria, $this->reclamo, ['estado' => 'infundado', 'respuesta' => 'Revisamos y la marca se mantiene.'])->assertSessionHasNoErrors();
    app(MunicipalidadActual::class)->limpiar();

    $props = propsDeInertia($this->actingAs($this->noApto->user)->get(rutaDePostulacion('resultados.show', $this->convocatoria)));
    $reclamo = $props['etapas'][0]['reclamo'];

    expect($reclamo['numero'])->toBe($this->reclamo->numeroVisible())
        ->and($reclamo['estado'])->toBe('infundado')
        ->and($reclamo['estado_etiqueta'])->toBe('Infundado')
        ->and($reclamo['respuesta'])->toBe('Revisamos y la marca se mantiene.')
        ->and($reclamo['texto'])->toContain('Pido que se revise')
        ->and($props['etapas'][0]['publicacion_id'])->toBe($this->publicacion->id);
});

test('un evaluador fuera del comité recibe 403 y con la municipalidad suspendida el personal no resuelve', function () {
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad)->conDobleFactor());

    resolverReclamoComo($ajeno, $this->convocatoria, $this->reclamo)->assertForbidden();

    enContextoGlobal(fn () => Municipalidad::query()->whereKey($this->municipalidad->id)->update(['estado' => EstadoMunicipalidad::Suspendida]));
    resolverReclamoComo($this->vocal, $this->convocatoria, $this->reclamo)->assertForbidden();

    expect(reclamoDe($this->publicacion, $this->noApto)->estado->value)->toBe('presentado');
});

test('se audita reclamo.resuelto con el código y el estado, sin el texto del reclamo ni la respuesta', function () {
    resolverReclamoComo($this->vocal, $this->convocatoria, $this->reclamo)->assertSessionHasNoErrors();

    [$auditoria] = auditoriasDe('reclamo.resuelto');

    expect($auditoria->detalle['estado'])->toBe('fundado')
        ->and($auditoria->detalle['codigo'])->toBeString()
        ->and(json_encode($auditoria->detalle))->not->toContain('corresponde corregir')->not->toContain('Pido que se revise')
        ->and($auditoria->actor_id)->toBe($this->vocal->id);
});

test('contrato de props de «Mis resultados» con la curricular y los finales publicados: la misma forma en ambas etapas', function () {
    $ahora = horaDeLaBd();
    $acta = enContextoGlobal(fn () => Acta::factory()->de($this->convocatoria)->create(['etapa' => 'finales', 'numero' => 1]));
    $finales = enContextoGlobal(fn () => Publicacion::factory()->de($this->convocatoria)->conPlazo($ahora->subHour(), $ahora->addDay())->create(['etapa' => 'finales', 'numero' => 1, 'acta_id' => $acta->id]));
    $postulacion = consultarSinAislamiento(fn () => Postulacion::query()->where('postulante_id', $this->noApto->id)->firstOrFail());
    // Los finales publican el detalle sin requisitos ni bonificaciones (solo el desempate).
    enContextoGlobal(fn () => ResultadoPublicado::factory()->de($finales, $postulacion)->create([
        'resultado' => 'accesitario',
        'detalle' => ['justificacion_desempate' => null],
        'publico' => ['curricular' => 10000, 'entrevista' => 8000, 'total' => 9000, 'bonificaciones' => (object) [], 'final' => 9000],
    ]));
    app(MunicipalidadActual::class)->limpiar();

    $props = propsDeInertia($this->actingAs($this->noApto->user)->get(rutaDePostulacion('resultados.show', $this->convocatoria)));
    $publicadas = array_values(array_filter($props['etapas'], fn (array $etapa): bool => $etapa['publicada']));

    expect(array_column($publicadas, 'etapa'))->toBe(['curricular', 'finales']);

    foreach ($publicadas as $etapa) {
        expect($etapa['detalle'])->toHaveKeys(['requisitos', 'bonificaciones'])
            ->and($etapa['detalle']['requisitos'])->toBeArray()
            ->and($etapa['detalle']['bonificaciones'])->toBeArray()
            ->and($etapa)->toHaveKeys(['publicacion_id', 'publicacion', 'plazo', 'puede_reclamar', 'reclamo', 'reclamos_anteriores', 'publico'])
            ->and($etapa['reclamos_anteriores'])->toBeArray();
    }

    expect($publicadas[1]['detalle']['requisitos'])->toBe([])
        ->and($publicadas[0]['detalle']['requisitos'])->not->toBe([]);
});
