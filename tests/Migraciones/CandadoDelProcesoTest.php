<?php

use App\Actions\Evaluacion\GuardarEvaluacionCurricular;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

// Rojo esperado hasta T490 (R-100, Regla 2). Aquí no hay la transacción de RefreshDatabase: la
// acción abre la suya y su primera sentencia de bloqueo es sobre `procesos_seleccion`.

test('la primera sentencia de bloqueo de una escritura de evaluación es sobre procesos_seleccion y ninguna bloquea convocatorias', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad);
    $puesto = puestosDeLaConvocatoria($convocatoria)[0];
    $vocal = miembroDelPanel($convocatoria);
    $postulacion = postulacionEnviadaEn($puesto);

    $marcas = marcasDelPuesto($puesto);
    app(MunicipalidadActual::class)->establecer($municipalidad);
    $this->actingAs($vocal);

    $consultas = [];
    DB::listen(function (QueryExecuted $consulta) use (&$consultas): void {
        $consultas[] = $consulta->sql;
    });

    app(GuardarEvaluacionCurricular::class)->ejecutar($vocal, $convocatoria, $postulacion, null, $marcas, [], null);

    $conCandado = array_values(array_filter($consultas, fn (string $sql): bool => str_contains($sql, 'for update')));

    expect($conCandado)->not->toBe([])
        ->and($conCandado[0])->toContain('from `procesos_seleccion`')
        ->and(collect($consultas)->contains(fn (string $sql): bool => str_contains($sql, 'from `convocatorias`') && str_contains($sql, 'for update')))->toBeFalse();
});
