<?php

use App\Actions\Convocatorias\CancelarConvocatoria;
use App\Actions\Convocatorias\GuardaDeConvocatoria;
use App\Enums\EstadoConvocatoria;
use App\Enums\TipoComunicado;
use App\Enums\TipoDocumento;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Services\LimitesDelPlan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T351: CancelarConvocatoria y la ruta rrhh.convocatorias.cancelar (US5-3;
// FR-027).

beforeEach(function () {
    Storage::fake('archivos');
});

function sustentoDeCancelacion(Convocatoria $convocatoria): DocumentoConvocatoria
{
    return documentoVerificado($convocatoria, TipoDocumento::SustentoCancelacion, ['nombre' => 'Resolución de cancelación']);
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeCancelacion(Convocatoria $convocatoria, ?DocumentoConvocatoria $sustento, array $cambios = []): array
{
    return [
        'motivo' => 'Se cancela por falta de presupuesto, según el informe de la Gerencia de Planeamiento.',
        'documento_id' => $sustento?->id,
        'version' => $convocatoria->version,
        ...$cambios,
    ];
}

function cancelar(Municipalidad $municipalidad, Convocatoria $convocatoria, array $datos): TestResponse
{
    return test()->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.convocatorias.cancelar', [$municipalidad, $convocatoria]), $datos);
}

test('una convocatoria fuera del borrador se cancela con motivo y sustento: comunicado, fecha de la BD y auditoría', function (EstadoConvocatoria $estado) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, $estado);
    $sustento = sustentoDeCancelacion($convocatoria);
    $antes = horaDeLaBd();

    cancelar($municipalidad, $convocatoria, datosDeCancelacion($convocatoria, $sustento))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]));

    $actual = convocatoriaFresca($convocatoria);
    $comunicado = consultarSinAislamiento(fn (): Comunicado => Comunicado::query()->where('convocatoria_id', $convocatoria->id)->sole());
    $auditorias = auditoriasDe('convocatoria.cancelada');

    expect($actual?->estado)->toBe(EstadoConvocatoria::Cancelada)
        ->and($actual?->cancelada_en?->greaterThanOrEqualTo($antes->startOfSecond()))->toBeTrue()
        ->and($actual?->version)->toBe($convocatoria->version + 1)
        ->and($comunicado->tipo)->toBe(TipoComunicado::Cancelacion)
        ->and($comunicado->documento_id)->toBe($sustento->id)
        ->and($comunicado->texto)->toContain('Se cancela por falta de presupuesto')
        ->and($auditorias)->toHaveCount(1)
        ->and(conClavesOrdenadas($auditorias[0]->detalle))->toBe(conClavesOrdenadas([
            'estado_anterior' => $estado->value,
            'estado_nuevo' => 'cancelada',
            'documento_id' => $sustento->id,
            'comunicado_id' => $comunicado->id,
        ]));
})->with([
    'publicada' => EstadoConvocatoria::Publicada,
    'en postulación' => EstadoConvocatoria::EnPostulacion,
    'cerrada' => EstadoConvocatoria::Cerrada,
    'en evaluación' => EstadoConvocatoria::EnEvaluacion,
]);

test('no se cancela un borrador ni una convocatoria en un estado final', function (EstadoConvocatoria $estado, string $mensaje) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, $estado);
    $sustento = sustentoDeCancelacion($convocatoria);

    cancelar($municipalidad, $convocatoria, datosDeCancelacion($convocatoria, $sustento))
        ->assertSessionHasErrors(['version' => $mensaje]);

    expect(convocatoriaFresca($convocatoria)?->estado)->toBe($estado)
        ->and(auditoriasDe('convocatoria.cancelada'))->toBe([]);
})->with([
    'borrador' => [EstadoConvocatoria::Borrador, CancelarConvocatoria::EN_BORRADOR],
    'finalizada' => [EstadoConvocatoria::Finalizada, GuardaDeConvocatoria::NO_EDITABLE],
    'desierta' => [EstadoConvocatoria::Desierta, GuardaDeConvocatoria::NO_EDITABLE],
    'cancelada' => [EstadoConvocatoria::Cancelada, GuardaDeConvocatoria::NO_EDITABLE],
]);

test('la cancelación exige motivo de hasta 1 000 caracteres y un sustento de cancelación verificado', function (Closure $datos, string $campo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada);
    $sustento = sustentoDeCancelacion($convocatoria);

    cancelar($municipalidad, $convocatoria, $datos($convocatoria, $sustento))->assertSessionHasErrors($campo);

    expect(convocatoriaFresca($convocatoria)?->estado)->toBe(EstadoConvocatoria::Publicada);
})->with([
    'sin motivo' => [fn (Convocatoria $c, DocumentoConvocatoria $s) => datosDeCancelacion($c, $s, ['motivo' => '']), 'motivo'],
    'motivo largo' => [fn (Convocatoria $c, DocumentoConvocatoria $s) => datosDeCancelacion($c, $s, ['motivo' => str_repeat('a', 1001)]), 'motivo'],
    'sin sustento' => [fn (Convocatoria $c) => datosDeCancelacion($c, null), 'documento_id'],
    'sustento de prórroga' => [fn (Convocatoria $c) => datosDeCancelacion($c, documentoVerificado($c, TipoDocumento::SustentoProrroga)), 'documento_id'],
    'sustento pendiente' => [fn (Convocatoria $c) => datosDeCancelacion($c, enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::factory()->de($c)->create(['tipo' => TipoDocumento::SustentoCancelacion]))), 'documento_id'],
    'sustento de otra convocatoria' => [fn (Convocatoria $c) => datosDeCancelacion($c, sustentoDeCancelacion(convocatoriaDelPortal(Municipalidad::factory()->create()))), 'documento_id'],
]);

test('una versión desfasada se rechaza', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada);
    $sustento = sustentoDeCancelacion($convocatoria);

    cancelar($municipalidad, $convocatoria, datosDeCancelacion($convocatoria, $sustento, ['version' => $convocatoria->version + 1]))
        ->assertSessionHasErrors(['version' => GuardaDeConvocatoria::CAMBIO_CONCURRENTE]);
});

test('la cancelada deja de contar para el límite del plan', function () {
    $plan = Plan::factory()->create(['max_convocatorias_activas' => 1]);
    $municipalidad = Municipalidad::factory()->for($plan)->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::EnPostulacion);
    $sustento = sustentoDeCancelacion($convocatoria);
    $limites = app(LimitesDelPlan::class);

    expect(consultarSinAislamiento(fn (): bool => $limites->puedePublicarConvocatoria($municipalidad)))->toBeFalse();

    cancelar($municipalidad, $convocatoria, datosDeCancelacion($convocatoria, $sustento))->assertSessionHasNoErrors();

    expect(consultarSinAislamiento(fn (): bool => $limites->puedePublicarConvocatoria($municipalidad)))->toBeTrue()
        ->and(consultarSinAislamiento(fn (): array => $limites->resumenDeConvocatorias($municipalidad))['en_uso'])->toBe(0);
});

test('el portal muestra la cancelación en la siguiente carga, con su comunicado y su sustento', function () {
    config(['municas.cache_convocatorias' => true]);
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada);
    $sustento = sustentoDeCancelacion($convocatoria);
    $detalle = route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]);
    propsDelPortal($detalle);

    cancelar($municipalidad, $convocatoria, datosDeCancelacion($convocatoria, $sustento))->assertSessionHasNoErrors();

    $props = propsDelPortal($detalle)['convocatoria'];

    expect($props['estado_efectivo'])->toBe('cancelada')
        ->and($props['comunicados'][0]['tipo'])->toBe('cancelacion')
        ->and($props['comunicados'][0]['documento']['id'])->toBe($sustento->id);
});

test('un evaluador recibe 403 y un RRHH de otra municipalidad 404', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Publicada);
    $sustento = sustentoDeCancelacion($convocatoria);
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $otra = Municipalidad::factory()->create();

    $this->actingAs($evaluador)->post(route('rrhh.convocatorias.cancelar', [$municipalidad, $convocatoria]), datosDeCancelacion($convocatoria, $sustento))->assertForbidden();
    $this->actingAs(rrhhDeConvocatorias($otra))->post(route('rrhh.convocatorias.cancelar', [$otra, $convocatoria]), datosDeCancelacion($convocatoria, $sustento))->assertNotFound();

    expect(convocatoriaFresca($convocatoria)?->estado)->toBe(EstadoConvocatoria::Publicada);
});
