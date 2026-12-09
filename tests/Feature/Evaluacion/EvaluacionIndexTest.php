<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\User;

// Rojo esperado hasta T491: panel de evaluación (FR-001, FR-002).

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1, 2]);
    [$this->puesto1, $this->puesto2] = puestosDeLaConvocatoria($this->convocatoria);
    $this->presidente = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
});

test('responde con las props del contrato: etapas, avance por puesto, ventana, permisos y hora del servidor', function () {
    $a = postulacionEnviadaEn($this->puesto1);
    postulacionEnviadaEn($this->puesto1);
    postulacionEnviadaEn($this->puesto2);
    enContextoGlobal(fn () => Evaluacion::factory()->de($a)->apta()->create());

    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'evaluacion.index', $this->convocatoria));
    $curricular = collect($props['etapas'])->firstWhere('etapa', 'curricular');

    expect($props['convocatoria']['codigo'])->toBe($this->convocatoria->codigo)
        ->and($props['es_comite'])->toBeTrue()
        ->and($props['es_rrhh'])->toBeFalse()
        ->and($props['hora_servidor'])->toBeString()
        ->and($props['puestos'])->toHaveCount(2)
        ->and($curricular['avance']['total'])->toBe(3)
        ->and($curricular['avance']['evaluadas'])->toBe(1)
        ->and($curricular['avance']['por_puesto'])->toHaveCount(2)
        ->and($curricular['ventana']['abierta'])->toBeTrue()
        ->and($curricular['puede']['evaluar'])->toBeTrue();

    $comoRrhh = propsDeInertia(verEvaluacionComo($this->presidente, 'evaluacion.index', $this->convocatoria));

    expect($comoRrhh['es_rrhh'])->toBeTrue()->and($comoRrhh['es_comite'])->toBeTrue();
});

test('un evaluador fuera del comité recibe 403', function () {
    $ajeno = crearUsuarioGlobal(User::factory()->evaluador($this->municipalidad)->conDobleFactor());

    verEvaluacionComo($ajeno, 'evaluacion.index', $this->convocatoria)->assertForbidden();
});

test('antes del cierre responde 403 según la Policy', function () {
    $ahora = horaDeLaBd();
    moverCronograma($this->convocatoria, [
        'postulacion_cierre_en' => $ahora->addHour(),
        'curricular_inicio_en' => $ahora->addHours(2),
        'curricular_fin_en' => $ahora->addHours(2)->addMinutes(30),
    ]);

    verEvaluacionComo($this->vocal, 'evaluacion.index', $this->convocatoria)->assertForbidden();
    verEvaluacionComo($this->presidente, 'evaluacion.index', $this->convocatoria)->assertForbidden();
});

test('el Súper Admin no entra y una cuenta de otra municipalidad recibe 404', function () {
    $otra = Municipalidad::factory()->create();
    $rrhhDeOtra = crearUsuarioGlobal(User::factory()->rrhh($otra)->conDobleFactor());

    verEvaluacionComo($rrhhDeOtra, 'evaluacion.index', $this->convocatoria)->assertNotFound();
    verEvaluacionComo(superAdminConDobleFactor(), 'evaluacion.index', $this->convocatoria)->assertForbidden();
});
