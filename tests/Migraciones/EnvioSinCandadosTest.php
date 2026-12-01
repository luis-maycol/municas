<?php

use App\Actions\Postulaciones\ConfirmarPostulacion;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use App\Services\ResultadoDelEnvio;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T398 (R-84). Aquí no hay la transacción de RefreshDatabase: el envío abre
// la suya y fija READ COMMITTED. Los candados se leen de performance_schema desde la propia
// transacción, justo antes de que se registre la auditoría (después del INSERT ... SELECT).

test('el envío corre en READ COMMITTED, su primera sentencia bloquea la fila de la postulación y no deja candados en la convocatoria', function () {
    Storage::fake('archivos');
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    app(MunicipalidadActual::class)->establecer($municipalidad);
    $this->actingAs($postulante->user);

    $consultas = [];
    DB::listen(function (QueryExecuted $consulta) use (&$consultas): void {
        $consultas[] = $consulta->sql;
    });

    $dentro = null;
    DB::connection()->beforeExecuting(function (string $sql) use (&$dentro): void {
        if ($dentro !== null || ! str_starts_with($sql, 'insert into `auditorias`')) {
            return;
        }

        $dentro = [];
        $dentro = [
            'aislamiento' => DB::selectOne('SELECT trx_isolation_level AS nivel FROM information_schema.innodb_trx WHERE trx_mysql_thread_id = CONNECTION_ID()', [], false)?->nivel,
            'candados' => DB::select(
                'SELECT object_name AS tabla, lock_type AS tipo, lock_mode AS modo FROM performance_schema.data_locks
                 WHERE thread_id = (SELECT thread_id FROM performance_schema.threads WHERE processlist_id = CONNECTION_ID())',
                [],
                false,
            ),
        ];
    });

    $resultado = app(ConfirmarPostulacion::class)->ejecutar($postulacion, $postulacion->revision, aceptacionesMarcadas($postulacion), '203.0.113.30');

    $inicio = array_search('SET TRANSACTION ISOLATION LEVEL READ COMMITTED', $consultas, true);
    $candados = collect($dentro['candados'] ?? []);

    expect($resultado->tipo)->toBe(ResultadoDelEnvio::ACEPTADO)
        ->and($dentro['aislamiento'] ?? null)->toBe('READ COMMITTED')
        ->and($inicio)->not->toBeFalse()
        ->and($consultas[$inicio + 1] ?? '')->toContain('from `postulaciones`')
        ->and($consultas[$inicio + 1] ?? '')->toContain('for update')
        ->and($candados->contains(fn (object $candado): bool => $candado->tabla === 'postulaciones' && $candado->tipo === 'RECORD' && str_starts_with($candado->modo, 'X')))->toBeTrue()
        ->and($candados->where('tabla', 'convocatorias')->all())->toBe([]);
});
