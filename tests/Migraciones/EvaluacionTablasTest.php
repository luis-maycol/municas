<?php

use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\Requisito;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

// Rojo esperado hasta T472: las 7 migraciones de la 006 (data-model.md). Se prueban con
// inserciones directas, porque las restricciones viven en la BD y no en los modelos (Principio IV).

afterEach(function () {
    // DatabaseMigrations deja la BD sin tablas al terminar: las pruebas con RefreshDatabase
    // que corran después en el mismo proceso deben volver a migrar.
    RefreshDatabaseState::$migrated = false;
});

/**
 * Mensaje (en minúsculas) del error de la BD al ejecutar `$insercion`, o `null` si no falló.
 */
function errorDeLaBd(Closure $insercion): ?string
{
    try {
        $insercion();
    } catch (QueryException $excepcion) {
        return mb_strtolower($excepcion->getMessage());
    }

    return null;
}

/**
 * Filas mínimas para insertar en las tablas de la 006: una postulación enviada con su versión,
 * el personal que la evalúa y un requisito de su puesto.
 *
 * @return array<string, int>
 */
function escenarioDeEvaluacion(): array
{
    return enContextoGlobal(function (): array {
        $postulacion = Postulacion::factory()->enviada()->create();
        $postulacion->refresh();
        $requisito = Requisito::factory()->create(['tenant_id' => $postulacion->tenant_id, 'puesto_id' => $postulacion->puesto_id]);
        $usuario = User::factory()->create(['rol' => Rol::Evaluador, 'tenant_id' => $postulacion->tenant_id]);

        return [
            'tenant_id' => $postulacion->tenant_id,
            'convocatoria_id' => $postulacion->convocatoria_id,
            'postulacion_id' => $postulacion->id,
            'version_postulacion_id' => (int) $postulacion->version_vigente_id,
            'puesto_id' => $postulacion->puesto_id,
            'requisito_id' => $requisito->id,
            'user_id' => $usuario->id,
        ];
    });
}

/**
 * @param  array<string, int>  $e
 * @param  array<string, mixed>  $cambios
 */
function insertarEvaluacion(array $e, array $cambios = []): int
{
    return DB::table('evaluaciones')->insertGetId([
        'tenant_id' => $e['tenant_id'],
        'convocatoria_id' => $e['convocatoria_id'],
        'postulacion_id' => $e['postulacion_id'],
        'version_postulacion_id' => $e['version_postulacion_id'],
        'puesto_id' => $e['puesto_id'],
        'created_at' => now(),
        'updated_at' => now(),
        ...$cambios,
    ]);
}

/**
 * @param  array<string, int>  $e
 * @param  array<string, mixed>  $cambios
 */
function insertarActa(array $e, array $cambios = []): int
{
    return DB::table('actas')->insertGetId([
        'tenant_id' => $e['tenant_id'],
        'convocatoria_id' => $e['convocatoria_id'],
        'etapa' => 'curricular',
        'numero' => 1,
        'resultados' => '{}',
        'huella_resultados' => str_repeat('a', 64),
        'generada_por' => $e['user_id'],
        'generada_en' => '2026-12-07 15:00:00.000000',
        'created_at' => '2026-12-07 15:00:00.000000',
        ...$cambios,
    ]);
}

/**
 * @param  array<string, int>  $e
 * @param  array<string, mixed>  $cambios
 */
function insertarPublicacion(array $e, int $actaId, array $cambios = []): int
{
    return DB::table('publicaciones')->insertGetId([
        'tenant_id' => $e['tenant_id'],
        'convocatoria_id' => $e['convocatoria_id'],
        'etapa' => 'curricular',
        'numero' => 1,
        'acta_id' => $actaId,
        'publicada_por' => $e['user_id'],
        'publicada_en' => '2026-12-07 16:00:00.000000',
        'reclamos_inicio_en' => '2026-12-08 13:00:00.000000',
        'reclamos_fin_en' => '2026-12-08 17:00:00.000000',
        'created_at' => '2026-12-07 16:00:00.000000',
        ...$cambios,
    ]);
}

/**
 * @param  array<string, int>  $e
 * @param  array<string, mixed>  $cambios
 */
function insertarReclamo(array $e, int $publicacionId, array $cambios = []): int
{
    return DB::table('reclamos')->insertGetId([
        'tenant_id' => $e['tenant_id'],
        'convocatoria_id' => $e['convocatoria_id'],
        'publicacion_id' => $publicacionId,
        'postulacion_id' => $e['postulacion_id'],
        'texto' => 'No estoy de acuerdo con mi resultado.',
        'presentado_en' => '2026-12-08 14:00:00.000000',
        'estado' => 'presentado',
        'created_at' => now(),
        'updated_at' => now(),
        ...$cambios,
    ]);
}

test('evaluaciones: una por postulación y los CHECK de observación, entrevista y desempate', function () {
    $e = escenarioDeEvaluacion();

    $id = insertarEvaluacion($e);

    expect(errorDeLaBd(fn () => insertarEvaluacion($e)))->toContain('duplicate entry')
        ->and(DB::table('evaluaciones')->where('id', $id)->value('estado_curricular'))->toBe('sin_evaluar')
        ->and(DB::table('evaluaciones')->where('id', $id)->value('estado_entrevista'))->toBe('pendiente')
        ->and((int) DB::table('evaluaciones')->where('id', $id)->value('version'))->toBe(1);

    DB::table('evaluaciones')->delete();

    // Bonificación no aceptada: la observación es obligatoria.
    expect(errorDeLaBd(fn () => insertarEvaluacion($e, ['discapacidad_aceptada' => 0])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarEvaluacion($e, ['ffaa_aceptada' => 0])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarEvaluacion($e, ['discapacidad_aceptada' => 0, 'discapacidad_observacion' => 'Sin sustento.'])))->toBeNull();

    DB::table('evaluaciones')->delete();

    $puntajes = ['entrevista_experiencia' => 1000, 'entrevista_conocimiento' => 800, 'entrevista_cultura' => 700, 'entrevista_razonamiento' => 600];

    // «No se presentó» no lleva puntajes; aprobada y desaprobada llevan los cuatro.
    expect(errorDeLaBd(fn () => insertarEvaluacion($e, ['estado_entrevista' => 'no_se_presento', ...$puntajes])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarEvaluacion($e, ['estado_entrevista' => 'aprobada'])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarEvaluacion($e, ['estado_entrevista' => 'desaprobada', 'entrevista_experiencia' => 500])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarEvaluacion($e, ['estado_entrevista' => 'aprobada', ...$puntajes])))->toBeNull();

    DB::table('evaluaciones')->delete();

    // La prioridad de desempate exige su justificación.
    expect(errorDeLaBd(fn () => insertarEvaluacion($e, ['prioridad_desempate' => 1])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarEvaluacion($e, ['prioridad_desempate' => 1, 'justificacion_desempate' => 'Mayor experiencia en el cargo.'])))->toBeNull();
});

test('marcas_requisito y procesos_seleccion: UNIQUE y observación obligatoria si no cumple', function () {
    $e = escenarioDeEvaluacion();
    $evaluacionId = insertarEvaluacion($e);
    $marca = fn (array $cambios = []): int => DB::table('marcas_requisito')->insertGetId([
        'tenant_id' => $e['tenant_id'],
        'evaluacion_id' => $evaluacionId,
        'requisito_id' => $e['requisito_id'],
        'cumple' => 1,
        'marcado_por' => $e['user_id'],
        'created_at' => now(),
        'updated_at' => now(),
        ...$cambios,
    ]);

    $marca();

    expect(errorDeLaBd(fn () => $marca()))->toContain('duplicate entry');

    DB::table('marcas_requisito')->delete();

    expect(errorDeLaBd(fn () => $marca(['cumple' => 0])))->toContain('check')
        ->and(errorDeLaBd(fn () => $marca(['cumple' => 0, 'observacion' => 'No presentó el título.'])))->toBeNull();

    $proceso = fn (): bool => DB::table('procesos_seleccion')->insert([
        'tenant_id' => $e['tenant_id'],
        'convocatoria_id' => $e['convocatoria_id'],
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $proceso();

    expect(errorDeLaBd($proceso))->toContain('duplicate entry');
});

test('actas y publicaciones: UNIQUE por etapa y número, un acta se publica una vez y el plazo es coherente', function () {
    $e = escenarioDeEvaluacion();
    $acta = insertarActa($e);

    expect(errorDeLaBd(fn () => insertarActa($e)))->toContain('duplicate entry')
        ->and(errorDeLaBd(fn () => insertarActa($e, ['numero' => 2])))->toBeNull();

    $publicacion = insertarPublicacion($e, $acta);

    // Un acta se publica una sola vez; el número de la publicación no se repite en la etapa.
    $otraActa = insertarActa($e, ['etapa' => 'finales']);

    expect(errorDeLaBd(fn () => insertarPublicacion($e, $acta, ['numero' => 2])))->toContain('duplicate entry')
        ->and(errorDeLaBd(fn () => insertarPublicacion($e, $otraActa, ['numero' => 1])))->toContain('duplicate entry')
        ->and(errorDeLaBd(fn () => insertarPublicacion($e, $otraActa, ['etapa' => 'finales', 'numero' => 1])))->toBeNull();

    $actaTres = insertarActa($e, ['numero' => 3]);

    // El plazo: ambos nulos o ambos con valor, y el inicio antes del fin.
    expect(errorDeLaBd(fn () => insertarPublicacion($e, $actaTres, ['numero' => 3, 'reclamos_fin_en' => null])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarPublicacion($e, $actaTres, ['numero' => 3, 'reclamos_inicio_en' => null])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarPublicacion($e, $actaTres, ['numero' => 3, 'reclamos_inicio_en' => '2026-12-08 17:00:00.000000', 'reclamos_fin_en' => '2026-12-08 17:00:00.000000'])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarPublicacion($e, $actaTres, ['numero' => 3, 'reclamos_inicio_en' => null, 'reclamos_fin_en' => null])))->toBeNull()
        ->and($publicacion)->toBeGreaterThan(0);
});

test('resultados_publicados y reclamos: UNIQUE por publicación y postulación, y la resolución del reclamo es coherente', function () {
    $e = escenarioDeEvaluacion();
    $publicacion = insertarPublicacion($e, insertarActa($e));

    $resultado = fn (): bool => DB::table('resultados_publicados')->insert([
        'tenant_id' => $e['tenant_id'],
        'publicacion_id' => $publicacion,
        'postulacion_id' => $e['postulacion_id'],
        'puesto_id' => $e['puesto_id'],
        'posicion' => 1,
        'codigo' => '7K3PQ9XD2M',
        'nombres' => 'Ana Quispe Huamán',
        'dni_parcial' => '****5678',
        'resultado' => 'apta',
        'publico' => '{}',
        'created_at' => '2026-12-08 12:00:00.000000',
        'puede_reclamar' => 1,
    ]);

    $resultado();

    expect(errorDeLaBd($resultado))->toContain('duplicate entry');

    insertarReclamo($e, $publicacion);

    // Un reclamo por publicación y postulación (FR-030).
    expect(errorDeLaBd(fn () => insertarReclamo($e, $publicacion)))->toContain('duplicate entry');

    DB::table('reclamos')->delete();

    expect(errorDeLaBd(fn () => insertarReclamo($e, $publicacion, ['estado' => 'fundado', 'respuesta' => 'Se corrige.'])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarReclamo($e, $publicacion, ['resuelto_en' => '2026-12-08 18:00:00.000000'])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarReclamo($e, $publicacion, ['estado' => 'infundado', 'resuelto_en' => '2026-12-08 18:00:00.000000'])))->toContain('check')
        ->and(errorDeLaBd(fn () => insertarReclamo($e, $publicacion, ['estado' => 'fundado', 'respuesta' => 'Se corrige.', 'resuelto_por' => $e['user_id'], 'resuelto_en' => '2026-12-08 18:00:00.000000'])))->toBeNull();
});

test('las claves foráneas usan restrictOnDelete: no se borra lo que ya tiene evaluación, acta o reclamo', function () {
    $e = escenarioDeEvaluacion();
    insertarEvaluacion($e);
    $publicacion = insertarPublicacion($e, insertarActa($e));
    insertarReclamo($e, $publicacion);

    expect(errorDeLaBd(fn () => DB::table('postulaciones')->where('id', $e['postulacion_id'])->delete()))->toContain('foreign key')
        ->and(errorDeLaBd(fn () => DB::table('actas')->delete()))->toContain('foreign key')
        ->and(errorDeLaBd(fn () => DB::table('publicaciones')->delete()))->toContain('foreign key')
        ->and(errorDeLaBd(fn () => Convocatoria::query()->withoutGlobalScopes()->whereKey($e['convocatoria_id'])->delete()))->toContain('foreign key');
});
