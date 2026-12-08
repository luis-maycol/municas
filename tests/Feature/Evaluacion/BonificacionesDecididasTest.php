<?php

use App\Enums\EstadoCurricular;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;

// Rojo esperado hasta T490: decisión de las bonificaciones declaradas (FR-007, FR-008).

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, ['bonificacion_discapacidad' => true, 'bonificacion_ffaa' => false]);
    $this->puesto = puestosDeLaConvocatoria($this->convocatoria)[0];
    $this->vocal = miembroDelPanel($this->convocatoria);
    $this->postulacion = postulacionEnviadaEn($this->puesto);
    declararBonificacion($this->postulacion, 'discapacidad');
});

function evaluacionDeBonificada(Postulacion $postulacion): ?Evaluacion
{
    return consultarSinAislamiento(fn (): ?Evaluacion => Evaluacion::query()->where('postulacion_id', $postulacion->id)->first());
}

test('mientras falte decidir una bonificación declarada y activa, la postulación sigue en curso aunque todo cumpla', function () {
    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, ['version' => null, 'marcas' => marcasDelPuesto($this->puesto)])
        ->assertSessionHasNoErrors();

    expect(evaluacionDeBonificada($this->postulacion)->estado_curricular)->toBe(EstadoCurricular::EnCurso);

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => evaluacionDeBonificada($this->postulacion)->version,
        'marcas' => [],
        'bonificaciones' => [['tipo' => 'discapacidad', 'aceptada' => true, 'observacion' => null]],
    ])->assertSessionHasNoErrors();

    $evaluacion = evaluacionDeBonificada($this->postulacion);

    expect($evaluacion->estado_curricular)->toBe(EstadoCurricular::Apta)
        ->and($evaluacion->discapacidad_aceptada)->toBeTrue()
        ->and($evaluacion->discapacidad_observacion)->toBeNull();
});

test('«no aceptada» sin observación da 422 y con observación queda registrada', function () {
    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => null,
        'marcas' => marcasDelPuesto($this->puesto),
        'bonificaciones' => [['tipo' => 'discapacidad', 'aceptada' => false, 'observacion' => '']],
    ])->assertSessionHasErrors('bonificaciones.0.observacion');

    expect(evaluacionDeBonificada($this->postulacion))->toBeNull();

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => null,
        'marcas' => marcasDelPuesto($this->puesto),
        'bonificaciones' => [['tipo' => 'discapacidad', 'aceptada' => false, 'observacion' => 'El certificado no está vigente.']],
    ])->assertSessionHasNoErrors();

    $evaluacion = evaluacionDeBonificada($this->postulacion);

    expect($evaluacion->discapacidad_aceptada)->toBeFalse()
        ->and($evaluacion->discapacidad_observacion)->toBe('El certificado no está vigente.')
        ->and($evaluacion->estado_curricular)->toBe(EstadoCurricular::Apta);
});

test('una bonificación no activa en la convocatoria se ignora y un tipo no declarado da 422', function () {
    declararBonificacion($this->postulacion, 'ffaa');

    guardarCurricularComo($this->vocal, $this->convocatoria, $this->postulacion, [
        'version' => null,
        'marcas' => marcasDelPuesto($this->puesto),
        'bonificaciones' => [
            ['tipo' => 'discapacidad', 'aceptada' => true, 'observacion' => null],
            ['tipo' => 'ffaa', 'aceptada' => true, 'observacion' => null],
        ],
    ])->assertSessionHasNoErrors();

    $evaluacion = evaluacionDeBonificada($this->postulacion);

    expect($evaluacion->ffaa_aceptada)->toBeNull()
        ->and($evaluacion->estado_curricular)->toBe(EstadoCurricular::Apta);

    $sinDeclarar = postulacionEnviadaEn($this->puesto);

    guardarCurricularComo($this->vocal, $this->convocatoria, $sinDeclarar, [
        'version' => null,
        'marcas' => marcasDelPuesto($this->puesto),
        'bonificaciones' => [['tipo' => 'discapacidad', 'aceptada' => true, 'observacion' => null]],
    ])->assertSessionHasErrors('bonificaciones.0.tipo');
});
