<?php

use App\Enums\EstadoMunicipalidad;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;

// Rojo esperado hasta T297: rutas rrhh.convocatorias.* y rrhh.puestos.* (FR-005, FR-038,
// SC-008). Las historias siguientes amplían el dataset (T359).

/**
 * Rutas del panel de convocatorias. Cada entrada: [método, nombre, usa {convocatoria},
 * usa {puesto}, datos].
 *
 * @return array<string, array{0: string, 1: string, 2: bool, 3: bool, 4: array<string, mixed>}>
 */
function rutasDeConvocatorias(): array
{
    return [
        'index' => ['get', 'rrhh.convocatorias.index', false, false, []],
        'create' => ['get', 'rrhh.convocatorias.create', false, false, []],
        'store' => ['post', 'rrhh.convocatorias.store', false, false, ['codigo' => 'CAS 900-2026', 'objeto' => 'Objeto.']],
        'show' => ['get', 'rrhh.convocatorias.show', true, false, []],
        'update' => ['patch', 'rrhh.convocatorias.update', true, false, ['codigo' => 'CAS 901-2026', 'objeto' => 'Objeto.', 'bonificacion_discapacidad' => true, 'bonificacion_ffaa' => true, 'version' => 1]],
        'destroy' => ['delete', 'rrhh.convocatorias.destroy', true, false, []],
        'puestos.store' => ['post', 'rrhh.puestos.store', true, false, ['version' => 1]],
        'puestos.update' => ['patch', 'rrhh.puestos.update', true, true, ['version' => 1]],
        'puestos.destroy' => ['delete', 'rrhh.puestos.destroy', true, true, ['version' => 1]],
        'puestos.ordenar' => ['post', 'rrhh.puestos.ordenar', true, false, ['ids' => [], 'version' => 1]],
    ];
}

dataset('rutas_de_convocatorias', rutasDeConvocatorias());

// Las rutas sin {convocatoria} no tienen un ID que cruzar: el slug de otra municipalidad lo
// rechaza el middleware `municipalidad` (cubierto en la 001).
dataset('rutas_con_convocatoria', array_filter(rutasDeConvocatorias(), fn (array $ruta): bool => $ruta[2]));

/**
 * Borrador con un puesto en la municipalidad.
 *
 * @return array{0: Convocatoria, 1: Puesto}
 */
function borradorConPuesto(Municipalidad $municipalidad): array
{
    return enContextoGlobal(function () use ($municipalidad): array {
        $convocatoria = Convocatoria::factory()->create(['tenant_id' => $municipalidad->id]);

        return [$convocatoria, Puesto::factory()->de($convocatoria)->create()];
    });
}

/**
 * URL de la ruta; `$convocatoriaId` y `$puestoId` permiten pedir IDs ajenos o inexistentes.
 */
function urlDeConvocatorias(string $nombre, Municipalidad $municipalidad, bool $usaConvocatoria, bool $usaPuesto, int $convocatoriaId, int $puestoId): string
{
    return route($nombre, array_filter([
        'municipalidad' => $municipalidad->slug,
        'convocatoria' => $usaConvocatoria ? $convocatoriaId : null,
        'puesto' => $usaPuesto ? $puestoId : null,
    ]));
}

/**
 * Página 404 sin `url` (que refleja la ruta pedida): idéntica para un ID ajeno y uno inexistente.
 *
 * @return array<string, mixed>
 */
function noEncontradoDeConvocatorias(TestResponse $respuesta): array
{
    $respuesta->assertNotFound()->assertInertia(fn ($pagina) => $pagina->component('errors/no-encontrado'));

    return Arr::except($respuesta->viewData('page'), ['url']);
}

/**
 * @return array{convocatorias: int, puestos: int, version: int|null}
 */
function estadoDeConvocatorias(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => [
        'convocatorias' => Convocatoria::query()->count(),
        'puestos' => Puesto::query()->count(),
        'version' => Convocatoria::query()->find($convocatoria->id)?->version,
    ]);
}

test('un evaluador recibe 403 en cada ruta de convocatorias', function (string $metodo, string $nombre, bool $usaConvocatoria, bool $usaPuesto, array $datos) {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $puesto] = borradorConPuesto($municipalidad);
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $antes = estadoDeConvocatorias($convocatoria);

    $this->actingAs($evaluador)
        ->{$metodo}(urlDeConvocatorias($nombre, $municipalidad, $usaConvocatoria, $usaPuesto, $convocatoria->id, $puesto->id), $datos)
        ->assertForbidden();

    expect(estadoDeConvocatorias($convocatoria))->toBe($antes);
})->with('rutas_de_convocatorias');

test('un postulante recibe 403 en cada ruta de convocatorias', function (string $metodo, string $nombre, bool $usaConvocatoria, bool $usaPuesto, array $datos) {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $puesto] = borradorConPuesto($municipalidad);
    $postulante = crearPostulante()->user;
    $antes = estadoDeConvocatorias($convocatoria);

    $this->actingAs($postulante)
        ->{$metodo}(urlDeConvocatorias($nombre, $municipalidad, $usaConvocatoria, $usaPuesto, $convocatoria->id, $puesto->id), $datos)
        ->assertForbidden();

    expect(estadoDeConvocatorias($convocatoria))->toBe($antes);
})->with('rutas_de_convocatorias');

test('un RRHH de otra municipalidad recibe el mismo 404 que con un ID inexistente', function (string $metodo, string $nombre, bool $usaConvocatoria, bool $usaPuesto, array $datos) {
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    [$convocatoriaPropia, $puestoPropio] = borradorConPuesto($propia);
    [$convocatoriaAjena, $puestoAjeno] = borradorConPuesto($ajena);
    $rrhh = rrhhDeConvocatorias($propia);
    $antes = estadoDeConvocatorias($convocatoriaAjena);

    $ajeno = $this->actingAs($rrhh)->{$metodo}(urlDeConvocatorias($nombre, $propia, $usaConvocatoria, $usaPuesto, $convocatoriaAjena->id, $puestoAjeno->id), $datos);
    $inexistente = $this->actingAs($rrhh)->{$metodo}(urlDeConvocatorias($nombre, $propia, $usaConvocatoria, $usaPuesto, 999999, 999999), $datos);

    expect(noEncontradoDeConvocatorias($ajeno))->toBe(noEncontradoDeConvocatorias($inexistente))
        ->and(estadoDeConvocatorias($convocatoriaAjena))->toBe($antes);

    if ($usaPuesto) {
        // Un puesto de otra convocatoria de la misma municipalidad tampoco se alcanza.
        [$otraConvocatoria] = borradorConPuesto($propia);

        noEncontradoDeConvocatorias($this->actingAs($rrhh)->{$metodo}(
            urlDeConvocatorias($nombre, $propia, true, true, $otraConvocatoria->id, $puestoPropio->id),
            $datos,
        ));
    }
})->with('rutas_con_convocatoria');

test('con la municipalidad suspendida, el RRHH consulta pero toda escritura se rechaza por solo.lectura', function (string $metodo, string $nombre, bool $usaConvocatoria, bool $usaPuesto, array $datos) {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $puesto] = borradorConPuesto($municipalidad);
    $rrhh = rrhhDeConvocatorias($municipalidad);
    $municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida])->save();
    $antes = estadoDeConvocatorias($convocatoria);

    $respuesta = $this->actingAs($rrhh)->{$metodo}(urlDeConvocatorias($nombre, $municipalidad, $usaConvocatoria, $usaPuesto, $convocatoria->id, $puesto->id), $datos);

    if ($metodo === 'get') {
        $respuesta->assertOk();
    } else {
        $respuesta->assertForbidden()->assertSee('La municipalidad está suspendida: solo se permite consultar.');
    }

    expect(estadoDeConvocatorias($convocatoria))->toBe($antes);
})->with('rutas_de_convocatorias');
