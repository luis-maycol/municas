<?php

use App\Actions\Postulaciones\ConfirmarPostulacion;
use App\Enums\ClaveTextoLegal;
use App\Enums\EstadoSustento;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Sustento;
use App\Models\TextoLegal;
use App\Models\VersionPostulacion;
use App\Services\MunicipalidadActual;
use App\Services\ResultadoDelEnvio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T398: ConfirmarPostulacion idempotente con `UNIQUE (postulacion_id,
// revision)` y `UNIQUE (postulacion_id, numero)` (FR-007, SC-004, R-83).

beforeEach(function () {
    Storage::fake('archivos');
});

test('dos envíos de la misma revisión dejan una sola versión con el mismo código y número', function () {
    $convocatoria = convocatoriaAbierta(Municipalidad::factory()->create());
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();
    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'confirmacion']));

    $versiones = versionesDe($postulacion);

    expect($versiones)->toHaveCount(1)
        ->and($versiones[0]->numero)->toBe(1)
        ->and(postulacionDe($postulante, $convocatoria)->codigo)->toBe($postulacion->codigo)
        ->and(auditoriasDe('postulacion.enviada'))->toHaveCount(1);
});

test('si otra petición inserta la versión de esa revisión justo antes, la acción captura el UNIQUE y devuelve la existente', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    app(MunicipalidadActual::class)->establecer($municipalidad);
    $this->actingAs($postulante->user);

    // La otra petición gana la carrera: su versión entra justo antes del INSERT ... SELECT.
    $competidora = null;
    DB::connection()->beforeExecuting(function (string $sql) use (&$competidora, $postulacion): void {
        if ($competidora !== null || ! str_starts_with($sql, 'INSERT INTO versiones_postulacion')) {
            return;
        }

        $competidora = false;
        $competidora = VersionPostulacion::factory()->de($postulacion)->create(['numero' => 1, 'revision' => $postulacion->revision]);
    });

    $resultado = app(ConfirmarPostulacion::class)->ejecutar($postulacion, $postulacion->revision, aceptacionesMarcadas($postulacion), '203.0.113.20');

    expect($competidora)->toBeInstanceOf(VersionPostulacion::class)
        ->and($resultado->tipo)->toBe(ResultadoDelEnvio::REPETIDO)
        ->and($resultado->version?->id)->toBe($competidora->id)
        ->and(versionesDe($postulacion))->toHaveCount(1);
});

test('una revisión distinta con el mismo número responde que se envió otra versión desde otra ventana', function () {
    $convocatoria = convocatoriaAbierta(Municipalidad::factory()->create());
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    // Otra ventana envió la revisión anterior como versión 1.
    enContextoGlobal(function () use ($postulacion): void {
        Postulacion::query()->whereKey($postulacion->id)->update(['revision' => 2]);
        VersionPostulacion::factory()->de($postulacion)->create(['numero' => 1, 'revision' => 1]);
    });

    enviarPostulacion($postulante, $convocatoria, 2)
        ->assertSessionHasErrors(['revision' => 'Se envió otra versión desde otra ventana; revisa tu postulación.']);

    expect(versionesDe($postulacion))->toHaveCount(1);
});

test('el reintento devuelve la versión existente aunque después cambie un texto legal o se rechace un sustento', function () {
    $convocatoria = convocatoriaAbierta(Municipalidad::factory()->create());
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)->assertSessionHasNoErrors();
    $enviada = versionesDe($postulacion)[0];

    enContextoGlobal(function () use ($postulacion): void {
        TextoLegal::query()->create([
            'clave' => ClaveTextoLegal::DjNepotismo,
            'version' => '2099-01',
            'titulo' => 'Declaración jurada de nepotismo',
            'contenido' => 'Texto nuevo.',
            'sha256' => hash('sha256', 'Texto nuevo.'),
            'vigente_desde' => horaDeLaBd()->subSecond(),
        ]);
        Sustento::query()->where('postulacion_id', $postulacion->id)->update([
            'estado' => EstadoSustento::Rechazado,
            'motivo_rechazo' => 'El archivo no es un PDF.',
            'sha256' => null,
            'tamano_bytes' => null,
        ]);
    });

    enviarPostulacion($postulante, $convocatoria, $postulacion->revision)
        ->assertSessionHasNoErrors()
        ->assertRedirect(rutaDePostulacion('show', $convocatoria, ['paso' => 'confirmacion']));

    expect(versionesDe($postulacion))->toHaveCount(1)
        ->and(versionesDe($postulacion)[0]->id)->toBe($enviada->id);
});
