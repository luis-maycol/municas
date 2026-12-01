<?php

use App\Enums\PeriodoContratado;
use App\Models\Municipalidad;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Models\VersionPostulacion;
use App\Services\MetricasDeUso;
use App\Services\MunicipalidadActual;
use App\Services\UsoDeAlmacenamiento;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T415: UsoDeAlmacenamiento, conectado a MetricasDeUso, «Mi plan» y el aviso
// del panel de RRHH (FR-017, FR-017a, R-92).

beforeEach(function () {
    Storage::fake('archivos');
});

const MEGA_DE_ALMACENAMIENTO = 1048576;

function usoDe(Municipalidad $municipalidad): int
{
    return consultarSinAislamiento(fn (): int => app(UsoDeAlmacenamiento::class)->bytes($municipalidad));
}

test('suma por municipalidad los sustentos verificados no borrados, los documentos verificados y las constancias', function () {
    $municipalidad = Municipalidad::factory()->create();
    $otra = Municipalidad::factory()->create();
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulacion = borradorCompletoDe(crearPostulante(), puestoDe($convocatoria));
    $requisito = enContextoGlobal(fn (): Requisito => puestoDe($convocatoria)->requisitos()->firstOrFail());

    enContextoGlobal(function () use ($postulacion, $requisito): void {
        // El borrador completo ya tiene un sustento verificado: se deja en 1 MB.
        Sustento::query()->where('postulacion_id', $postulacion->id)->update(['tamano_bytes' => MEGA_DE_ALMACENAMIENTO, 'tamano_declarado_bytes' => MEGA_DE_ALMACENAMIENTO]);
        Sustento::factory()->de($postulacion)->paraRequisito($requisito)->verificado()->create(['tamano_declarado_bytes' => 2 * MEGA_DE_ALMACENAMIENTO, 'borrado_en' => horaDeLaBd()]);
        Sustento::factory()->de($postulacion)->paraRequisito($requisito)->pendiente()->create(['tamano_declarado_bytes' => 4 * MEGA_DE_ALMACENAMIENTO]);
        Sustento::factory()->de($postulacion)->paraRequisito($requisito)->rechazado()->create(['tamano_declarado_bytes' => 8 * MEGA_DE_ALMACENAMIENTO]);
        VersionPostulacion::factory()->de($postulacion)->create(['constancia_clave' => 'tenants/x/constancia.pdf', 'constancia_bytes' => 40_000]);
    });
    ocuparAlmacenamiento($municipalidad, 3 * MEGA_DE_ALMACENAMIENTO);
    ocuparAlmacenamiento($otra, 16 * MEGA_DE_ALMACENAMIENTO);

    // Más las bases verificadas de la convocatoria abierta, si las tiene: se suman por su tamaño real.
    $documentos = consultarSinAislamiento(fn (): int => (int) DB::table('documentos_convocatoria')
        ->where('tenant_id', $municipalidad->id)->where('estado', 'verificado')->sum('tamano_bytes'));

    expect(usoDe($municipalidad))->toBe(MEGA_DE_ALMACENAMIENTO + 40_000 + $documentos)
        ->and($documentos)->toBeGreaterThanOrEqual(3 * MEGA_DE_ALMACENAMIENTO)
        ->and(usoDe($otra))->toBe(16 * MEGA_DE_ALMACENAMIENTO);
});

test('con un plan de 1 MB la subida y el envío funcionan igual', function () {
    [$municipalidad] = municipalidadEnPlan(planDeCambio('Mínimo', ['max_almacenamiento_mb' => 1]));
    ocuparAlmacenamiento($municipalidad, 2 * MEGA_DE_ALMACENAMIENTO);
    $convocatoria = convocatoriaAbierta($municipalidad);
    $postulante = crearPostulante();
    $postulacion = borradorCompletoDe($postulante, puestoDe($convocatoria));
    $requisito = enContextoGlobal(fn (): Requisito => puestoDe($convocatoria)->requisitos()->firstOrFail());

    iniciarSubidaDeSustento($postulante, $convocatoria, ['requisito_id' => $requisito->id, 'tamano_bytes' => 2 * MEGA_DE_ALMACENAMIENTO])->assertOk();
    enContextoGlobal(fn () => Sustento::query()->where('postulacion_id', $postulacion->id)->where('estado', 'pendiente')->update(['desvinculado_en' => horaDeLaBd()]));

    enviarPostulacion($postulante, $convocatoria, postulacionDe($postulante, $convocatoria)->revision)->assertSessionHasNoErrors();
    expect(versionesDe($postulacion))->toHaveCount(1);
});

test('el aviso devuelve 80 o 100, cuenta una sola vez en llamadas seguidas y sigue al plan actual', function () {
    $plan = planDeCambio('Chico', ['max_almacenamiento_mb' => 10]);
    [$municipalidad] = municipalidadEnPlan($plan);
    $uso = app(UsoDeAlmacenamiento::class);
    $aviso = fn (): ?int => consultarSinAislamiento(fn (): ?int => $uso->aviso($municipalidad->fresh()));

    expect($aviso())->toBeNull();

    // Los bytes quedan en caché unos minutos (R-92): se vacía para ver el uso nuevo.
    ocuparAlmacenamiento($municipalidad, 9 * MEGA_DE_ALMACENAMIENTO);
    cache()->flush();

    $sumas = 0;
    DB::listen(function (QueryExecuted $consulta) use (&$sumas): void {
        $sumas += str_contains(strtolower($consulta->sql), 'sum(') ? 1 : 0;
    });

    expect($aviso())->toBe(80);
    $sumasDeLaPrimera = $sumas;
    expect($aviso())->toBe(80);
    $sumasDeDosLlamadas = $sumas;

    $plan->forceFill(['max_almacenamiento_mb' => 9])->save();
    expect($aviso())->toBe(100);

    $plan->forceFill(['max_almacenamiento_mb' => 100])->save();
    expect($aviso())->toBeNull()
        ->and($sumasDeLaPrimera)->toBeGreaterThan(0)
        ->and($sumasDeDosLlamadas)->toBe($sumasDeLaPrimera);
});

test('las métricas del Súper Admin, «Mi plan» y el aviso del panel muestran la misma cifra', function () {
    [$municipalidad, $rrhh] = municipalidadEnPlan(planDeCambio('Uno', ['max_almacenamiento_mb' => 1]), PeriodoContratado::Anual);
    ocuparAlmacenamiento($municipalidad, 3 * MEGA_DE_ALMACENAMIENTO);
    $postulante = crearPostulante();

    $metricas = consultarSinAislamiento(fn (): array => app(MetricasDeUso::class)->porMunicipalidad($municipalidad->fresh()));
    app(MunicipalidadActual::class)->limpiar();
    $miPlan = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)));
    app(MunicipalidadActual::class)->limpiar();
    $delPostulante = propsDeInertia($this->actingAs($postulante->user)->get(route('postulante.perfil.show')));

    expect($metricas['almacenamiento_bytes'])->toBe(3 * MEGA_DE_ALMACENAMIENTO)
        ->and($miPlan['uso']['almacenamiento_bytes'])->toBe(3 * MEGA_DE_ALMACENAMIENTO)
        ->and($miPlan['avisoAlmacenamiento'])->toBe(100)
        ->and($delPostulante['avisoAlmacenamiento'] ?? null)->toBeNull();
});
