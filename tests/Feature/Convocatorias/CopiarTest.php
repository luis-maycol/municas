<?php

use App\Enums\EstadoConvocatoria;
use App\Enums\GrupoRequisito;
use App\Enums\TipoEtapaEvaluacion;
use App\Http\Requests\Rrhh\GuardarConvocatoriaRequest;
use App\Models\ComiteMiembro;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Municipalidad;
use App\Models\Prorroga;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T354: CopiarConvocatoria y la ruta rrhh.convocatorias.copiar (US6-1 a
// US6-4; FR-028, R-76).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Convocatoria finalizada con dos puestos (tres requisitos), evaluación 70/30, bonificación de
 * FF. AA. apagada, comité, documentos, comunicado, prórroga y la marca de suspensión.
 */
function convocatoriaParaCopiar(Municipalidad $municipalidad): Convocatoria
{
    $convocatoria = publicadaCompleta($municipalidad, ['codigo' => 'CAS 004-2026-MDS', 'objeto' => 'Contratar personal para Obras.', 'bonificacion_ffaa' => false]);

    enContextoGlobal(function () use ($convocatoria): void {
        $convocatoria->forceFill(['estado' => EstadoConvocatoria::Finalizada, 'afectada_por_suspension' => true])->save();
        EtapaEvaluacion::query()->where('convocatoria_id', $convocatoria->id)->where('tipo', TipoEtapaEvaluacion::Curricular)->update(['peso_porcentaje' => 70]);
        EtapaEvaluacion::query()->where('convocatoria_id', $convocatoria->id)->where('tipo', TipoEtapaEvaluacion::Entrevista)->update(['peso_porcentaje' => 30]);

        $chofer = Puesto::factory()->de($convocatoria)->create(['cargo' => 'Chofer', 'orden' => 2, 'plazas' => 2]);
        Requisito::factory()->de($chofer)->create(['grupo' => GrupoRequisito::Formacion, 'descripcion' => 'Secundaria completa.', 'orden' => 1]);
        Requisito::factory()->de($chofer)->create(['grupo' => GrupoRequisito::Conocimientos, 'descripcion' => 'Licencia A-IIb.', 'orden' => 2]);

        Comunicado::factory()->de($convocatoria)->create();
        Prorroga::factory()->de($convocatoria)->create();
    });

    return convocatoriaFresca($convocatoria);
}

function copiar(Municipalidad $municipalidad, Convocatoria $origen, string $codigo): TestResponse
{
    return test()->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.convocatorias.copiar', [$municipalidad, $origen]), ['codigo' => $codigo]);
}

function copiaDe(Convocatoria $origen): ?Convocatoria
{
    return consultarSinAislamiento(fn (): ?Convocatoria => Convocatoria::query()->where('origen_id', $origen->id)->with(['puestos.requisitos', 'etapasEvaluacion'])->first());
}

/**
 * Puestos y requisitos sin ids ni fechas, para comparar la copia con el origen.
 *
 * @return list<array<string, mixed>>
 */
function puestosComparables(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => Puesto::query()
        ->where('convocatoria_id', $convocatoria->id)
        ->with('requisitos')
        ->orderBy('orden')
        ->orderBy('id')
        ->get()
        ->map(fn (Puesto $puesto): array => [
            ...$puesto->only(['cargo', 'unidad_organica', 'plazas', 'remuneracion_centimos', 'lugar_prestacion', 'duracion_contrato', 'orden']),
            'requisitos' => $puesto->requisitos->map(fn (Requisito $requisito): array => [$requisito->grupo->value, $requisito->descripcion, $requisito->orden])->all(),
        ])
        ->all());
}

test('la copia es un borrador con el objeto, las bonificaciones, los puestos, los requisitos y la evaluación', function () {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaParaCopiar($municipalidad);

    $respuesta = copiar($municipalidad, $origen, 'CAS 010-2026-MDS')->assertSessionHasNoErrors();

    $copia = copiaDe($origen);
    $respuesta->assertRedirect(route('rrhh.convocatorias.show', [$municipalidad, $copia]));

    expect($copia)->not->toBeNull()
        ->and($copia?->tenant_id)->toBe($municipalidad->id)
        ->and($copia?->codigo)->toBe('CAS 010-2026-MDS')
        ->and($copia?->estado)->toBe(EstadoConvocatoria::Borrador)
        ->and($copia?->version)->toBe(1)
        ->and($copia?->objeto)->toBe('Contratar personal para Obras.')
        ->and($copia?->bonificacion_discapacidad)->toBeTrue()
        ->and($copia?->bonificacion_ffaa)->toBeFalse()
        ->and(puestosComparables($copia))->toBe(puestosComparables($origen))
        ->and($copia?->etapasEvaluacion->sortBy(fn (EtapaEvaluacion $etapa) => $etapa->tipo->value)->map->only(['tipo', 'peso_porcentaje', 'puntaje_maximo', 'puntaje_minimo'])->values()->all())
        ->toEqual(consultarSinAislamiento(fn () => $origen->etapasEvaluacion()->get())->sortBy(fn (EtapaEvaluacion $etapa) => $etapa->tipo->value)->map->only(['tipo', 'peso_porcentaje', 'puntaje_maximo', 'puntaje_minimo'])->values()->all());
});

test('los puestos y requisitos copiados tienen identidad nueva', function () {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaParaCopiar($municipalidad);

    copiar($municipalidad, $origen, 'CAS 010-2026-MDS')->assertSessionHasNoErrors();

    $copia = copiaDe($origen);
    $idsOrigen = consultarSinAislamiento(fn (): array => Requisito::query()->whereIn('puesto_id', Puesto::query()->where('convocatoria_id', $origen->id)->pluck('id'))->pluck('id')->all());
    $idsCopia = $copia?->puestos->flatMap->requisitos->pluck('id')->all() ?? [];

    expect($idsCopia)->toHaveCount(count($idsOrigen))
        ->and(array_intersect($idsCopia, $idsOrigen))->toBe([])
        ->and(array_intersect($copia?->puestos->pluck('id')->all() ?? [], consultarSinAislamiento(fn (): array => $origen->puestos()->pluck('id')->all())))->toBe([]);
});

test('no copia fechas, comité, documentos, comunicados, prórrogas ni la marca de suspensión', function () {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaParaCopiar($municipalidad);

    copiar($municipalidad, $origen, 'CAS 010-2026-MDS')->assertSessionHasNoErrors();

    $copia = copiaDe($origen);

    foreach (Convocatoria::CRONOGRAMA as $campo) {
        expect($copia?->getAttribute($campo))->toBeNull();
    }

    expect($copia?->publicada_en)->toBeNull()
        ->and($copia?->cancelada_en)->toBeNull()
        ->and($copia?->afectada_por_suspension)->toBeFalse()
        ->and(consultarSinAislamiento(fn (): array => [
            ComiteMiembro::query()->where('convocatoria_id', $copia?->id)->count(),
            DocumentoConvocatoria::query()->where('convocatoria_id', $copia?->id)->count(),
            Comunicado::query()->where('convocatoria_id', $copia?->id)->count(),
            Prorroga::query()->where('convocatoria_id', $copia?->id)->count(),
        ]))->toBe([0, 0, 0, 0]);
});

test('la copia se audita con su origen', function () {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaParaCopiar($municipalidad);

    copiar($municipalidad, $origen, 'CAS 010-2026-MDS')->assertSessionHasNoErrors();

    $auditorias = auditoriasDe('convocatoria.copiada');

    expect($auditorias)->toHaveCount(1)
        ->and($auditorias[0]->tenant_id)->toBe($municipalidad->id)
        ->and($auditorias[0]->sujeto_id)->toBe(copiaDe($origen)?->id)
        ->and(conClavesOrdenadas($auditorias[0]->detalle))->toBe(conClavesOrdenadas(['origen_id' => $origen->id, 'codigo' => 'CAS 010-2026-MDS']));
});

test('editar la copia no cambia la original', function () {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaParaCopiar($municipalidad);
    $antes = puestosComparables($origen);
    copiar($municipalidad, $origen, 'CAS 010-2026-MDS')->assertSessionHasNoErrors();
    $copia = copiaDe($origen);
    $puesto = $copia?->puestos->first();

    $this->actingAs(rrhhDeConvocatorias($municipalidad))
        ->delete(route('rrhh.puestos.destroy', [$municipalidad, $copia, $puesto]), ['version' => $copia?->version])
        ->assertSessionHasNoErrors();

    expect(puestosComparables($origen))->toBe($antes)
        ->and(puestosComparables($copia))->toHaveCount(1);
});

test('se puede copiar desde cualquier estado, también un borrador o una cancelada', function (EstadoConvocatoria $estado) {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaDelPortal($municipalidad, $estado);

    copiar($municipalidad, $origen, 'CAS COPIA')->assertSessionHasNoErrors();

    expect(copiaDe($origen)?->estado)->toBe(EstadoConvocatoria::Borrador);
})->with([
    'borrador' => EstadoConvocatoria::Borrador,
    'en postulación' => EstadoConvocatoria::EnPostulacion,
    'desierta' => EstadoConvocatoria::Desierta,
    'cancelada' => EstadoConvocatoria::Cancelada,
]);

test('el código nuevo es obligatorio, de hasta 60 caracteres y único en la municipalidad', function (Closure $codigo, string $mensaje) {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaParaCopiar($municipalidad);

    copiar($municipalidad, $origen, $codigo($origen))->assertSessionHasErrors(['codigo' => $mensaje]);

    expect(copiaDe($origen))->toBeNull();
})->with([
    'repetido' => [fn (Convocatoria $origen) => $origen->codigo, GuardarConvocatoriaRequest::CODIGO_REPETIDO],
    'vacío' => [fn () => '', 'Falta el código de la convocatoria.'],
    'largo' => [fn () => str_repeat('A', 61), 'El código puede tener hasta 60 caracteres.'],
]);

test('el mismo código de otra municipalidad sí se acepta', function () {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaParaCopiar($municipalidad);
    convocatoriaDelPortal(Municipalidad::factory()->create(), EstadoConvocatoria::Publicada, ['codigo' => 'CAS 010-2026-MDS']);

    copiar($municipalidad, $origen, 'CAS 010-2026-MDS')->assertSessionHasNoErrors();

    expect(copiaDe($origen))->not->toBeNull();
});

test('copiar una convocatoria de otra municipalidad responde 404 y un evaluador recibe 403', function () {
    $municipalidad = Municipalidad::factory()->create();
    $origen = convocatoriaParaCopiar($municipalidad);
    $otra = Municipalidad::factory()->create();
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());

    copiar($otra, $origen, 'CAS AJENA')->assertNotFound();

    $this->actingAs($evaluador)
        ->post(route('rrhh.convocatorias.copiar', [$municipalidad, $origen]), ['codigo' => 'CAS EVALUADOR'])
        ->assertForbidden();

    expect(copiaDe($origen))->toBeNull();
});
