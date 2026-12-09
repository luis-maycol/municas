<?php

use App\Actions\Reclamos\RegistrarReclamo;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Services\MunicipalidadActual;
use App\Services\ResultadoDelReclamo;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

// R-108, Regla 1. Aquí no hay la transacción de RefreshDatabase: el reclamo abre la suya y fija
// READ COMMITTED. El nivel se lee desde la propia transacción, justo antes de que se registre la
// auditoría (después del INSERT ... SELECT), y el SQL crudo debe filtrar `tenant_id`.

/**
 * Publicación con plazo abierto y el resultado de una postulación enviada que puede reclamar.
 *
 * @return array{0: Municipalidad, 1: Publicacion, 2: Postulacion}
 */
function publicacionConPostulacion(): array
{
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaEnEvaluacion($municipalidad);
    $postulante = crearPostulante();
    $ahora = horaDeLaBd();

    return enContextoGlobal(function () use ($municipalidad, $convocatoria, $postulante, $ahora): array {
        $postulacion = Postulacion::factory()->de(puestoDe($convocatoria))->enviada()->create(['postulante_id' => $postulante->id]);
        $publicacion = Publicacion::factory()->de($convocatoria)->conPlazo($ahora->subHour(), $ahora->addHour())->create();
        ResultadoPublicado::factory()->de($publicacion, $postulacion)->create();

        return [$municipalidad, $publicacion, $postulacion->refresh()];
    });
}

test('el reclamo corre en READ COMMITTED y el INSERT ... SELECT filtra tenant_id en cada tabla', function () {
    [$municipalidad, $publicacion, $postulacion] = publicacionConPostulacion();
    app(MunicipalidadActual::class)->establecer($municipalidad);

    $consultas = [];
    DB::listen(function (QueryExecuted $consulta) use (&$consultas): void {
        $consultas[] = $consulta->sql;
    });

    $dentro = null;
    DB::connection()->beforeExecuting(function (string $sql) use (&$dentro): void {
        if ($dentro !== null || ! str_starts_with($sql, 'insert into `auditorias`')) {
            return;
        }

        $dentro = DB::selectOne('SELECT trx_isolation_level AS nivel FROM information_schema.innodb_trx WHERE trx_mysql_thread_id = CONNECTION_ID()', [], false)?->nivel;
    });

    $resultado = app(RegistrarReclamo::class)->ejecutar($postulacion, $publicacion, 'Texto del reclamo.');
    $insert = collect($consultas)->first(fn (string $sql): bool => str_starts_with(trim($sql), 'INSERT INTO reclamos'));

    expect($resultado->tipo)->toBe(ResultadoDelReclamo::ACEPTADO)
        ->and($dentro)->toBe('READ COMMITTED')
        ->and($insert)->toContain('p.tenant_id = ?')
        ->and($insert)->toContain('rp.tenant_id')
        ->and($insert)->toContain('po.tenant_id = p.tenant_id')
        ->and($insert)->toContain('CURRENT_TIMESTAMP(6)')
        ->and(consultarSinAislamiento(fn (): string => (string) Reclamo::query()->value('tenant_id')))->toBe((string) $municipalidad->id);
});

test('la publicación de otra municipalidad no admite el reclamo aunque se conozca su id', function () {
    [$municipalidad, , $postulacion] = publicacionConPostulacion();
    [, $ajena] = publicacionConPostulacion();
    app(MunicipalidadActual::class)->establecer($municipalidad);

    $resultado = app(RegistrarReclamo::class)->ejecutar($postulacion, $ajena, 'Texto del reclamo.');

    expect($resultado->fueAceptado())->toBeFalse()
        ->and(consultarSinAislamiento(fn (): int => Reclamo::query()->count()))->toBe(0);
});
