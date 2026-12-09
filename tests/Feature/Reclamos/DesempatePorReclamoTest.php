<?php

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Reclamo;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// `FijarDesempate` acepta `reclamo_id` (FR-031, R-109): con los finales ya publicados el orden solo
// se corrige con un reclamo fundado de una de las postulaciones del grupo empatado.

beforeEach(function () {
    Storage::fake('archivos');

    $this->municipalidad = Municipalidad::factory()->create();
    $this->convocatoria = convocatoriaEnEvaluacion($this->municipalidad, plazas: [1]);
    [$this->puesto] = puestosDeLaConvocatoria($this->convocatoria);
    $this->rrhh = miembroDelPanel($this->convocatoria, Rol::Rrhh, CargoComite::Presidente);
    $this->vocal = miembroDelPanel($this->convocatoria);
    abrirLosFinales($this->convocatoria);

    $this->uno = postulacionEnviadaEn($this->puesto);
    $this->otro = postulacionEnviadaEn($this->puesto);
    evaluarConEntrevista($this->uno, 4500);
    evaluarConEntrevista($this->otro, 4500);
});

/**
 * @param  array<string, mixed>  $datos
 */
function desempatarComo($usuario, $convocatoria, array $datos): TestResponse
{
    $url = rutaDeEvaluacion('desempates.update', $convocatoria);
    app(MunicipalidadActual::class)->limpiar();

    return test()->actingAs($usuario)->put($url, $datos);
}

test('con los finales publicados el desempate exige un reclamo fundado de una postulación del grupo', function () {
    desempatarComo($this->vocal, $this->convocatoria, ['puesto_id' => $this->puesto->id, 'orden' => [$this->uno->id, $this->otro->id], 'justificacion' => 'Sorteo inicial.'])->assertSessionHasNoErrors();
    $finales = publicarLosFinales($this->convocatoria, $this->rrhh);
    $nuevoOrden = ['puesto_id' => $this->puesto->id, 'orden' => [$this->otro->id, $this->uno->id], 'justificacion' => 'Se corrige el sorteo.'];

    desempatarComo($this->vocal, $this->convocatoria, $nuevoOrden)->assertSessionHasErrors('plazo');

    $reclamo = enContextoGlobal(fn (): Reclamo => Reclamo::factory()->fundado()->create([
        'tenant_id' => $this->convocatoria->tenant_id,
        'convocatoria_id' => $this->convocatoria->id,
        'publicacion_id' => $finales->id,
        'postulacion_id' => $this->otro->id,
    ]));

    desempatarComo($this->vocal, $this->convocatoria, [...$nuevoOrden, 'reclamo_id' => $reclamo->id + 1000])->assertSessionHasErrors('reclamo_id');
    desempatarComo($this->vocal, $this->convocatoria, [...$nuevoOrden, 'reclamo_id' => $reclamo->id])->assertSessionHasNoErrors();

    $prioridad = fn (Postulacion $postulacion): ?int => consultarSinAislamiento(fn (): ?int => Evaluacion::query()->where('postulacion_id', $postulacion->id)->value('prioridad_desempate'));
    [$auditoria] = array_slice(auditoriasDe('evaluacion.desempate_fijado'), -1);

    expect($prioridad($this->otro))->toBe(1)
        ->and($prioridad($this->uno))->toBe(2)
        ->and($auditoria->detalle['reclamo_id'])->toBe($reclamo->id);
});

test('la pantalla de finales trae los pesos de cada etapa, el puntaje curricular por fila y el reclamo fundado que corrige', function () {
    $props = propsDeInertia(verEvaluacionComo($this->vocal, 'finales.index', $this->convocatoria));
    $fila = $props['puestos'][0]['resultados'][0];

    expect($props['pesos'])->toBe(['curricular' => 40, 'entrevista' => 60])
        ->and($fila['curricular'])->toBeInt()
        ->and($fila['reclamo_fundado'])->toBeNull()
        ->and($props['empates'][0]['reclamo_fundado'])->toBeNull();
});
