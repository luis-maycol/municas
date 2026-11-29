<?php

use App\Enums\EstadoMunicipalidad;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

// Acceso a todas las rutas del panel de convocatorias (FR-005, FR-038, SC-008): 403 por rol y
// 404 cruzado en cada una. El dataset sale de `Route::getRoutes()` (T359): una ruta nueva con
// esos prefijos queda cubierta sin tocar esta prueba.

beforeEach(function () {
    Storage::fake('archivos');
});

/**
 * Prefijos de nombre de las rutas del panel de convocatorias que cubre esta prueba.
 *
 * @var list<string>
 */
const PREFIJOS_DEL_PANEL_DE_CONVOCATORIAS = [
    'rrhh.convocatorias.',
    'rrhh.puestos.',
    'rrhh.cronograma.',
    'rrhh.evaluacion.',
    'rrhh.comite.',
    'rrhh.documentos.',
    'rrhh.comunicados.',
    'rrhh.prorrogas.',
];

/**
 * Datos mínimos de las rutas que los piden. El rol, el tenant y `solo.lectura` se deciden
 * antes de validar, así que las demás rutas van sin datos.
 *
 * @var array<string, array<string, mixed>>
 */
const DATOS_DE_RUTAS_DE_CONVOCATORIAS = [
    'rrhh.convocatorias.store' => ['codigo' => 'CAS 900-2026', 'objeto' => 'Objeto.'],
    'rrhh.convocatorias.update' => ['codigo' => 'CAS 901-2026', 'objeto' => 'Objeto.', 'bonificacion_discapacidad' => true, 'bonificacion_ffaa' => true, 'version' => 1],
    'rrhh.puestos.store' => ['version' => 1],
    'rrhh.puestos.update' => ['version' => 1],
    'rrhh.puestos.destroy' => ['version' => 1],
    'rrhh.puestos.ordenar' => ['ids' => [], 'version' => 1],
];

/**
 * Rutas del panel de convocatorias leídas de `Route::getRoutes()`. Pest arma los datasets
 * antes de crear la aplicación de cada prueba, así que se arranca una sola vez para leerlas.
 * Cada entrada: [método, nombre, usa {convocatoria}, usa {puesto}, usa {documento}, datos].
 *
 * @return array<string, array{0: string, 1: string, 2: bool, 3: bool, 4: bool, 5: array<string, mixed>}>
 */
function rutasDeConvocatorias(): array
{
    static $rutas = null;

    if ($rutas !== null) {
        return $rutas;
    }

    $aplicacion = require __DIR__.'/../../../bootstrap/app.php';
    $aplicacion->make(Kernel::class)->bootstrap();

    $rutas = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Ruta $ruta): bool => Str::startsWith((string) $ruta->getName(), PREFIJOS_DEL_PANEL_DE_CONVOCATORIAS))
        ->mapWithKeys(function (Ruta $ruta): array {
            $nombre = (string) $ruta->getName();
            $parametros = $ruta->parameterNames();

            return [Str::after($nombre, 'rrhh.') => [
                strtolower(Arr::first(array_diff($ruta->methods(), ['HEAD']))),
                $nombre,
                in_array('convocatoria', $parametros, true),
                in_array('puesto', $parametros, true),
                in_array('documento', $parametros, true),
                DATOS_DE_RUTAS_DE_CONVOCATORIAS[$nombre] ?? [],
            ]];
        })
        ->sortKeys()
        ->all();

    // El arranque registra un manejador de errores y otro de excepciones; se quitan para no
    // dejarle a PHPUnit manejadores ajenos (prueba «risky»).
    restore_error_handler();
    restore_exception_handler();
    $aplicacion->flush();

    return $rutas;
}

dataset('rutas_de_convocatorias', fn (): array => rutasDeConvocatorias());

// Las rutas sin {convocatoria} no tienen un ID que cruzar: el slug de otra municipalidad lo
// rechaza el middleware `municipalidad` (cubierto en la 001).
dataset('rutas_con_convocatoria', fn (): array => array_filter(rutasDeConvocatorias(), fn (array $ruta): bool => $ruta[2]));

/**
 * Borrador con un puesto y un documento verificado en la municipalidad.
 *
 * @return array{0: Convocatoria, 1: Puesto, 2: DocumentoConvocatoria}
 */
function borradorConPuesto(Municipalidad $municipalidad): array
{
    $convocatoria = enContextoGlobal(fn (): Convocatoria => Convocatoria::factory()->create(['tenant_id' => $municipalidad->id]));
    $puesto = enContextoGlobal(fn (): Puesto => Puesto::factory()->de($convocatoria)->create());

    return [$convocatoria, $puesto, documentoVerificado($convocatoria)];
}

/**
 * URL de la ruta; los IDs permiten pedir convocatorias, puestos o documentos ajenos o
 * inexistentes.
 *
 * @param  array{0: string, 1: string, 2: bool, 3: bool, 4: bool, 5: array<string, mixed>}  $ruta
 */
function urlDeConvocatorias(array $ruta, Municipalidad $municipalidad, int $convocatoriaId, int $puestoId, int $documentoId): string
{
    [, $nombre, $usaConvocatoria, $usaPuesto, $usaDocumento] = $ruta;

    return route($nombre, array_filter([
        'municipalidad' => $municipalidad->slug,
        'convocatoria' => $usaConvocatoria ? $convocatoriaId : null,
        'puesto' => $usaPuesto ? $puestoId : null,
        'documento' => $usaDocumento ? $documentoId : null,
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
 * @return array{convocatorias: int, puestos: int, documentos: int, version: int|null}
 */
function estadoDeConvocatorias(Convocatoria $convocatoria): array
{
    return consultarSinAislamiento(fn (): array => [
        'convocatorias' => Convocatoria::query()->count(),
        'puestos' => Puesto::query()->count(),
        'documentos' => DocumentoConvocatoria::query()->count(),
        'version' => Convocatoria::query()->find($convocatoria->id)?->version,
    ]);
}

test('el dataset cubre todas las rutas del panel de convocatorias', function () {
    $nombres = collect(Route::getRoutes()->getRoutes())
        ->map(fn (Ruta $ruta): string => (string) $ruta->getName())
        ->filter(fn (string $nombre): bool => Str::startsWith($nombre, PREFIJOS_DEL_PANEL_DE_CONVOCATORIAS))
        ->sort()
        ->values()
        ->all();

    expect(collect(rutasDeConvocatorias())->pluck(1)->sort()->values()->all())->toBe($nombres)
        ->and($nombres)->not->toBeEmpty()
        ->and(array_diff(array_keys(DATOS_DE_RUTAS_DE_CONVOCATORIAS), $nombres))->toBe([]);
});

test('un evaluador recibe 403 en cada ruta de convocatorias', function (string $metodo, string $nombre, bool $usaConvocatoria, bool $usaPuesto, bool $usaDocumento, array $datos) {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $puesto, $documento] = borradorConPuesto($municipalidad);
    $ruta = [$metodo, $nombre, $usaConvocatoria, $usaPuesto, $usaDocumento, $datos];
    $evaluador = crearUsuarioGlobal(User::factory()->evaluador($municipalidad)->conDobleFactor());
    $antes = estadoDeConvocatorias($convocatoria);

    $this->actingAs($evaluador)
        ->{$metodo}(urlDeConvocatorias($ruta, $municipalidad, $convocatoria->id, $puesto->id, $documento->id), $datos)
        ->assertForbidden();

    expect(estadoDeConvocatorias($convocatoria))->toBe($antes);
})->with('rutas_de_convocatorias');

test('un postulante recibe 403 en cada ruta de convocatorias', function (string $metodo, string $nombre, bool $usaConvocatoria, bool $usaPuesto, bool $usaDocumento, array $datos) {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $puesto, $documento] = borradorConPuesto($municipalidad);
    $ruta = [$metodo, $nombre, $usaConvocatoria, $usaPuesto, $usaDocumento, $datos];
    $postulante = crearPostulante()->user;
    $antes = estadoDeConvocatorias($convocatoria);

    $this->actingAs($postulante)
        ->{$metodo}(urlDeConvocatorias($ruta, $municipalidad, $convocatoria->id, $puesto->id, $documento->id), $datos)
        ->assertForbidden();

    expect(estadoDeConvocatorias($convocatoria))->toBe($antes);
})->with('rutas_de_convocatorias');

test('un RRHH de otra municipalidad recibe el mismo 404 que con un ID inexistente', function (string $metodo, string $nombre, bool $usaConvocatoria, bool $usaPuesto, bool $usaDocumento, array $datos) {
    $ruta = [$metodo, $nombre, $usaConvocatoria, $usaPuesto, $usaDocumento, $datos];
    $propia = Municipalidad::factory()->create();
    $ajena = Municipalidad::factory()->create();
    [, $puestoPropio, $documentoPropio] = borradorConPuesto($propia);
    [$convocatoriaAjena, $puestoAjeno, $documentoAjeno] = borradorConPuesto($ajena);
    $rrhh = rrhhDeConvocatorias($propia);
    $antes = estadoDeConvocatorias($convocatoriaAjena);

    $ajeno = $this->actingAs($rrhh)->{$metodo}(urlDeConvocatorias($ruta, $propia, $convocatoriaAjena->id, $puestoAjeno->id, $documentoAjeno->id), $datos);
    $inexistente = $this->actingAs($rrhh)->{$metodo}(urlDeConvocatorias($ruta, $propia, 999999, 999999, 999999), $datos);

    expect(noEncontradoDeConvocatorias($ajeno))->toBe(noEncontradoDeConvocatorias($inexistente))
        ->and(estadoDeConvocatorias($convocatoriaAjena))->toBe($antes);

    if ($usaPuesto || $usaDocumento) {
        // Un puesto o un documento de otra convocatoria de la misma municipalidad tampoco se
        // alcanza.
        [$otraConvocatoria] = borradorConPuesto($propia);

        noEncontradoDeConvocatorias($this->actingAs($rrhh)->{$metodo}(
            urlDeConvocatorias($ruta, $propia, $otraConvocatoria->id, $puestoPropio->id, $documentoPropio->id),
            $datos,
        ));
    }
})->with('rutas_con_convocatoria');

test('con la municipalidad suspendida, el RRHH consulta pero toda escritura se rechaza por solo.lectura', function (string $metodo, string $nombre, bool $usaConvocatoria, bool $usaPuesto, bool $usaDocumento, array $datos) {
    $municipalidad = Municipalidad::factory()->create();
    [$convocatoria, $puesto, $documento] = borradorConPuesto($municipalidad);
    $ruta = [$metodo, $nombre, $usaConvocatoria, $usaPuesto, $usaDocumento, $datos];
    $rrhh = rrhhDeConvocatorias($municipalidad);
    $municipalidad->forceFill(['estado' => EstadoMunicipalidad::Suspendida])->save();
    $antes = estadoDeConvocatorias($convocatoria);

    $respuesta = $this->actingAs($rrhh)->{$metodo}(urlDeConvocatorias($ruta, $municipalidad, $convocatoria->id, $puesto->id, $documento->id), $datos);

    if ($nombre === 'rrhh.documentos.show') {
        $respuesta->assertRedirect();
    } elseif ($metodo === 'get') {
        $respuesta->assertOk();
    } else {
        $respuesta->assertForbidden()->assertSee('La municipalidad está suspendida: solo se permite consultar.');
    }

    expect(estadoDeConvocatorias($convocatoria))->toBe($antes);
})->with('rutas_de_convocatorias');
