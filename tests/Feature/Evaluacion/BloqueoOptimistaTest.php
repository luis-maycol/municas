<?php

use App\Enums\CargoComite;
use App\Models\Evaluacion;
use App\Models\Municipalidad;

// Rojo esperado hasta T490: bloqueo optimista por `version` (FR-039, R-100).

test('el segundo miembro que guarda con la misma versión recibe 422 y no se pierde ninguna marca del primero', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad, requisitos: 3);
    $puesto = puestosDeLaConvocatoria($convocatoria)[0];
    $vocal = miembroDelPanel($convocatoria);
    $secretario = miembroDelPanel($convocatoria, cargo: CargoComite::Secretario);
    $postulacion = postulacionEnviadaEn($puesto);
    $requisitos = requisitosDelPuesto($puesto);

    guardarCurricularComo($vocal, $convocatoria, $postulacion, ['version' => null, 'marcas' => [['requisito_id' => $requisitos[0]->id, 'cumple' => true, 'observacion' => null]]])
        ->assertSessionHasNoErrors();
    $cargada = consultarSinAislamiento(fn (): int => Evaluacion::query()->where('postulacion_id', $postulacion->id)->firstOrFail()->version);

    guardarCurricularComo($vocal, $convocatoria, $postulacion, ['version' => $cargada, 'marcas' => [['requisito_id' => $requisitos[1]->id, 'cumple' => true, 'observacion' => null]]])
        ->assertSessionHasNoErrors();

    guardarCurricularComo($secretario, $convocatoria, $postulacion, ['version' => $cargada, 'marcas' => [['requisito_id' => $requisitos[2]->id, 'cumple' => false, 'observacion' => 'Distinto.']]])
        ->assertSessionHasErrors(['version' => 'Otro miembro del comité guardó cambios en esta evaluación mientras estaba abierta. Recargamos la ficha con lo último guardado; conviene revisarla y volver a marcar si hace falta.']);

    $evaluacion = consultarSinAislamiento(fn (): Evaluacion => Evaluacion::query()->with('marcas')->where('postulacion_id', $postulacion->id)->firstOrFail());

    expect($evaluacion->marcas->pluck('requisito_id')->sort()->values()->all())->toBe([$requisitos[0]->id, $requisitos[1]->id])
        ->and($evaluacion->version)->toBe($cargada + 1);
});

test('si dos miembros cargan una postulación sin evaluar, el segundo que guarda recibe 422', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad);
    $puesto = puestosDeLaConvocatoria($convocatoria)[0];
    $vocal = miembroDelPanel($convocatoria);
    $secretario = miembroDelPanel($convocatoria, cargo: CargoComite::Secretario);
    $postulacion = postulacionEnviadaEn($puesto);

    guardarCurricularComo($vocal, $convocatoria, $postulacion, ['version' => null, 'marcas' => marcasDelPuesto($puesto)])->assertSessionHasNoErrors();
    guardarCurricularComo($secretario, $convocatoria, $postulacion, ['version' => null, 'marcas' => marcasDelPuesto($puesto)])->assertSessionHasErrors('version');
});
