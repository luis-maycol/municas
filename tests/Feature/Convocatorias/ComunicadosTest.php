<?php

use App\Actions\Convocatorias\PublicarComunicado;
use App\Enums\EstadoConvocatoria;
use App\Enums\TipoComunicado;
use App\Enums\TipoDocumento;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Routing\Route as RutaDeLaravel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T350: PublicarComunicado, su FormRequest, ComunicadoController y la ruta
// rrhh.comunicados.store (US5-1, US5-2, US5-4; FR-025, FR-026).

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeComunicado(array $cambios = []): array
{
    return [
        'tipo' => 'comunicado',
        'titulo' => 'Comunicado N.° 1: lugar de la entrevista',
        'texto' => 'La entrevista personal será en el auditorio de la municipalidad.',
        ...$cambios,
    ];
}

function publicarComunicado(Municipalidad $municipalidad, Convocatoria $convocatoria, array $datos): TestResponse
{
    return test()->actingAs(rrhhDeConvocatorias($municipalidad))
        ->post(route('rrhh.comunicados.store', [$municipalidad, $convocatoria]), $datos);
}

/**
 * @return list<Comunicado>
 */
function comunicadosPublicados(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => Comunicado::query()->where('convocatoria_id', $convocatoria->id)->orderBy('id')->get()->all());
}

test('RRHH publica un comunicado o una fe de erratas en una convocatoria publicada, y se audita', function (string $tipo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);

    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado(['tipo' => $tipo]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]));

    $comunicados = comunicadosPublicados($convocatoria);
    $auditorias = auditoriasDe('comunicado.publicado');

    expect($comunicados)->toHaveCount(1)
        ->and($comunicados[0]->tipo->value)->toBe($tipo)
        ->and($comunicados[0]->titulo)->toBe('Comunicado N.° 1: lugar de la entrevista')
        ->and($comunicados[0]->documento_id)->toBeNull()
        ->and($comunicados[0]->publicado_en)->not->toBeNull()
        ->and($auditorias)->toHaveCount(1)
        ->and($auditorias[0]->tenant_id)->toBe($municipalidad->id)
        ->and(conClavesOrdenadas($auditorias[0]->detalle))->toBe(conClavesOrdenadas([
            'comunicado_id' => $comunicados[0]->id,
            'tipo' => $tipo,
            'documento_id' => null,
        ]));
})->with(['comunicado', 'fe_de_erratas']);

test('un comunicado se puede publicar en cualquier estado después del borrador', function (EstadoConvocatoria $estado) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad, $estado);

    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado())->assertSessionHasNoErrors();

    expect(comunicadosPublicados($convocatoria))->toHaveCount(1);
})->with([
    'en postulación' => EstadoConvocatoria::EnPostulacion,
    'cerrada' => EstadoConvocatoria::Cerrada,
    'en evaluación' => EstadoConvocatoria::EnEvaluacion,
    'cancelada' => EstadoConvocatoria::Cancelada,
]);

test('el comunicado puede llevar un PDF verificado de la convocatoria, que se descarga en el portal', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $adjunto = documentoVerificado($convocatoria, TipoDocumento::AdjuntoComunicado, ['nombre' => 'Relación de aptos']);

    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado(['documento_id' => $adjunto->id]))->assertSessionHasNoErrors();

    $comunicado = propsDelPortal(route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]))['convocatoria']['comunicados'][0];

    expect($comunicado['documento']['id'])->toBe($adjunto->id);
    $this->get($comunicado['documento']['url'])->assertStatus(302);
});

test('el documento del comunicado debe ser un adjunto verificado de la misma convocatoria', function (Closure $documento) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);

    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado(['documento_id' => $documento($convocatoria)]))
        ->assertSessionHasErrors('documento_id');

    expect(comunicadosPublicados($convocatoria))->toBe([]);
})->with([
    'pendiente' => [fn (Convocatoria $c) => enContextoGlobal(fn (): int => DocumentoConvocatoria::factory()->de($c)->create(['tipo' => TipoDocumento::AdjuntoComunicado])->id)],
    'de otra convocatoria' => [fn () => documentoVerificado(publicadaCompleta(Municipalidad::factory()->create()), TipoDocumento::AdjuntoComunicado)->id],
    'las bases' => [fn (Convocatoria $c) => enContextoGlobal(fn (): int => DocumentoConvocatoria::query()->where('convocatoria_id', $c->id)->where('tipo', TipoDocumento::Bases)->firstOrFail()->id)],
]);

test('título y texto son obligatorios, con sus máximos', function (array $cambios, string $campo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);

    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado($cambios))->assertSessionHasErrors($campo);

    expect(comunicadosPublicados($convocatoria))->toBe([]);
})->with([
    'sin título' => [['titulo' => ''], 'titulo'],
    'título largo' => [['titulo' => str_repeat('a', 151)], 'titulo'],
    'sin texto' => [['texto' => ''], 'texto'],
    'texto largo' => [['texto' => str_repeat('a', 5001)], 'texto'],
]);

test('los tipos que publica el sistema no se pueden enviar a mano', function (string $tipo) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);

    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado(['tipo' => $tipo]))->assertSessionHasErrors('tipo');

    expect(comunicadosPublicados($convocatoria))->toBe([]);
})->with(['prorroga', 'cancelacion', 'cambio_cronograma', 'otro']);

test('en un borrador no se publican comunicados', function () {
    $municipalidad = Municipalidad::factory()->create();
    $borrador = borradorCompleto($municipalidad);

    publicarComunicado($municipalidad, $borrador, datosDeComunicado())
        ->assertSessionHasErrors(['version' => PublicarComunicado::EN_BORRADOR]);

    expect(comunicadosPublicados($borrador))->toBe([]);
});

test('publicar un comunicado sube la versión de la convocatoria', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);

    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado())->assertSessionHasNoErrors();

    expect(convocatoriaFresca($convocatoria)?->version)->toBe($convocatoria->version + 1);
});

test('un comunicado no se edita ni se borra: no hay rutas, la Policy lo niega y el modelo lo impide', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);
    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado())->assertSessionHasNoErrors();
    $comunicado = comunicadosPublicados($convocatoria)[0];

    $rutasQueCambian = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RutaDeLaravel $ruta): bool => str_contains($ruta->uri(), 'comunicados'))
        ->filter(fn (RutaDeLaravel $ruta): bool => array_intersect($ruta->methods(), ['PUT', 'PATCH', 'DELETE']) !== [])
        ->map(fn (RutaDeLaravel $ruta): string => $ruta->uri())
        ->values()
        ->all();

    expect($rutasQueCambian)->toBe([])
        ->and(Gate::forUser($rrhh)->allows('update', $comunicado))->toBeFalse()
        ->and(Gate::forUser($rrhh)->allows('delete', $comunicado))->toBeFalse()
        ->and(fn () => consultarSinAislamiento(fn () => $comunicado->forceFill(['titulo' => 'Otro'])->save()))->toThrow(LogicException::class, Comunicado::INMUTABLE)
        ->and(fn () => consultarSinAislamiento(fn () => $comunicado->delete()))->toThrow(LogicException::class, Comunicado::INMUTABLE);
});

test('el comunicado aparece en el detalle público en la siguiente carga', function () {
    config(['municas.cache_convocatorias' => true]);
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $detalle = route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]);
    propsDelPortal($detalle);

    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado())->assertSessionHasNoErrors();

    expect(array_column(propsDelPortal($detalle)['convocatoria']['comunicados'], 'titulo'))->toBe(['Comunicado N.° 1: lugar de la entrevista']);
});

test('un evaluador recibe 403 y un RRHH de otra municipalidad 404', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $otra = Municipalidad::factory()->create();

    $this->actingAs($evaluador)->post(route('rrhh.comunicados.store', [$municipalidad, $convocatoria]), datosDeComunicado())->assertForbidden();

    $this->actingAs(rrhhDeConvocatorias($otra))->post(route('rrhh.comunicados.store', [$otra, $convocatoria]), datosDeComunicado())->assertNotFound();

    expect(comunicadosPublicados($convocatoria))->toBe([]);
});

test('el panel lista los comunicados de la convocatoria en orden', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaCompleta($municipalidad);
    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado(['titulo' => 'Primero']))->assertSessionHasNoErrors();
    publicarComunicado($municipalidad, $convocatoria, datosDeComunicado(['titulo' => 'Segundo', 'tipo' => 'fe_de_erratas']))->assertSessionHasNoErrors();

    $comunicados = propsDeInertia($this->actingAs(rrhhDeConvocatorias($municipalidad))->get(route('rrhh.convocatorias.show', [$municipalidad, $convocatoria])))['comunicados'];

    expect(array_column($comunicados, 'titulo'))->toBe(['Primero', 'Segundo'])
        ->and($comunicados[1]['tipo'])->toBe(TipoComunicado::FeDeErratas->value);
});
