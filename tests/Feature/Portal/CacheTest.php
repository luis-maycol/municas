<?php

use App\Actions\Convocatorias\EditarConvocatoria;
use App\Actions\Convocatorias\GuardarCronograma;
use App\Actions\Convocatorias\GuardarEvaluacion;
use App\Actions\Convocatorias\GuardarPuesto;
use App\Actions\Convocatorias\OrdenarPuestos;
use App\Actions\Convocatorias\PublicarConvocatoria;
use App\Actions\Convocatorias\QuitarPuesto;
use App\Actions\Municipalidades\CorregirIdentificadorCorto;
use App\Actions\Municipalidades\DarDeBajaMunicipalidad;
use App\Actions\Municipalidades\ReactivarMunicipalidad;
use App\Actions\Municipalidades\SuspenderMunicipalidad;
use App\Enums\EstadoConvocatoria;
use App\Enums\GrupoRequisito;
use App\Enums\TipoDocumento;
use App\Jobs\VerificarDocumento;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Services\CatalogoDeConvocatorias;
use App\Services\MunicipalidadActual;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;

// Rojo esperado hasta T335: caché del portal (T334) e invalidación después del commit desde las
// acciones de la 004 y de la 001 (T335) (FR-034, SC-004, R-69).

beforeEach(function () {
    config(['municas.cache_convocatorias' => true]);
    Storage::fake('archivos');
});

function claveDelIndiceDelPortal(): string
{
    return 'portal-convocatorias:'.basename(base_path()).':indice';
}

function claveDelDetalleDelPortal(Convocatoria $convocatoria): string
{
    return 'portal-convocatorias:'.basename(base_path()).':detalle:'.$convocatoria->id;
}

/**
 * Carga el catálogo y el detalle para dejarlos en la caché. Con `$slug`, no lo busca (así no
 * cuenta como consulta del portal).
 */
function calentarPortal(Convocatoria $convocatoria, ?string $slug = null): void
{
    $slug ??= convocatoriaFresca($convocatoria)?->municipalidad->slug;

    propsDelPortal(route('portal.index'));
    propsDelPortal(route('portal.convocatorias.show', [$slug, $convocatoria->id]));
}

/**
 * Consultas a las tablas que lee el portal mientras se ejecuta `$accion`.
 */
function consultasDelPortalDurante(Closure $accion): int
{
    $total = 0;
    $escuchando = true;

    DB::listen(function (QueryExecuted $consulta) use (&$total, &$escuchando): void {
        if ($escuchando && preg_match('/`(convocatorias|puestos|requisitos|comunicados|documentos_convocatoria|municipalidades|provincias)`/', $consulta->sql) === 1) {
            $total++;
        }
    });

    $accion();
    $escuchando = false;

    return $total;
}

/**
 * Caché por defecto cuyo `get` o `put` lanza una excepción, como un Redis caído.
 */
function cacheDelPortalQueFallaEn(string $operacion): void
{
    Cache::extend('falla-portal', fn (): Repository => Cache::repository(new class($operacion) extends ArrayStore
    {
        public function __construct(private readonly string $operacion)
        {
            parent::__construct();
        }

        public function get($key)
        {
            if ($this->operacion === 'get') {
                throw new RuntimeException('Redis no responde al leer');
            }

            return parent::get($key);
        }

        public function put($key, $value, $seconds)
        {
            if ($this->operacion === 'put') {
                throw new RuntimeException('Redis no responde al guardar');
            }

            return parent::put($key, $value, $seconds);
        }
    }));

    config(['cache.stores.falla-portal' => ['driver' => 'falla-portal'], 'cache.default' => 'falla-portal']);
}

/**
 * Ejecuta `$accion` como RRHH de la municipalidad, con su tenant, como lo haría el panel.
 */
function comoRrhhDelPortal(Municipalidad $municipalidad, Closure $accion): void
{
    test()->actingAs(rrhhDeConvocatorias($municipalidad));
    app(MunicipalidadActual::class)->establecer($municipalidad);

    try {
        $accion();
    } finally {
        app(MunicipalidadActual::class)->limpiar();
    }
}

/**
 * Convocatoria publicada con el inicio en el futuro y dos puestos: se puede editar con fe de
 * erratas.
 */
function publicadaParaInvalidar(Municipalidad $municipalidad): Convocatoria
{
    $convocatoria = publicadaCompleta($municipalidad);

    enContextoGlobal(function () use ($convocatoria): void {
        $chofer = Puesto::factory()->de($convocatoria)->create(['cargo' => 'Chofer', 'orden' => 2]);
        Requisito::factory()->de($chofer)->create(['grupo' => GrupoRequisito::Formacion]);
    });

    return convocatoriaFresca($convocatoria);
}

test('la segunda carga del catálogo y del detalle no consulta las tablas del portal', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = convocatoriaDelPortal($municipalidad);

    $primera = consultasDelPortalDurante(fn () => calentarPortal($convocatoria, $municipalidad->slug));
    $segunda = consultasDelPortalDurante(fn () => calentarPortal($convocatoria, $municipalidad->slug));

    expect($primera)->toBeGreaterThan(0)
        ->and($segunda)->toBe(0);
});

test('las claves de la caché llevan la versión desplegada', function () {
    $convocatoria = convocatoriaDelPortal(Municipalidad::factory()->create());

    calentarPortal($convocatoria);

    expect(Cache::has(claveDelIndiceDelPortal()))->toBeTrue()
        ->and(Cache::has(claveDelDetalleDelPortal($convocatoria)))->toBeTrue();
});

test('un borrador no se guarda en la caché del detalle', function () {
    $municipalidad = Municipalidad::factory()->create();
    $borrador = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Borrador);
    app(MunicipalidadActual::class)->limpiar();

    $this->get(route('portal.convocatorias.show', [$municipalidad->slug, $borrador->id]))->assertNotFound();

    expect(Cache::has(claveDelDetalleDelPortal($borrador)))->toBeFalse();
});

test('si la caché falla, el portal responde con los datos de MySQL y reporta el error', function (string $operacion) {
    $convocatoria = convocatoriaDelPortal(Municipalidad::factory()->create(), EstadoConvocatoria::Publicada, ['codigo' => 'CAS SIN CACHE']);
    Exceptions::fake();
    cacheDelPortalQueFallaEn($operacion);
    $slug = convocatoriaFresca($convocatoria)?->municipalidad->slug;

    $catalogo = propsDelPortal(route('portal.index'));
    $detalle = propsDelPortal(route('portal.convocatorias.show', [$slug, $convocatoria->id]));

    expect(array_column($catalogo['convocatorias']['data'], 'codigo'))->toBe(['CAS SIN CACHE'])
        ->and($detalle['convocatoria']['codigo'])->toBe('CAS SIN CACHE');
    Exceptions::assertReported(RuntimeException::class);
})->with(['al leer' => 'get', 'al guardar' => 'put']);

test('con el interruptor apagado el portal no usa la caché', function () {
    config(['municas.cache_convocatorias' => false]);
    $convocatoria = convocatoriaDelPortal(Municipalidad::factory()->create());
    calentarPortal($convocatoria);

    $consultas = consultasDelPortalDurante(fn () => calentarPortal($convocatoria));

    expect($consultas)->toBeGreaterThan(0)
        ->and(Cache::has(claveDelIndiceDelPortal()))->toBeFalse();
});

test('un cambio visible borra la caché del catálogo y del detalle después del commit', function (Closure $cambiar) {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaParaInvalidar($municipalidad);
    calentarPortal($convocatoria);

    $cambiar($municipalidad, $convocatoria);

    expect(Cache::has(claveDelIndiceDelPortal()))->toBeFalse()
        ->and(Cache::has(claveDelDetalleDelPortal($convocatoria)))->toBeFalse();
})->with([
    'editar los datos' => [fn (Municipalidad $m, Convocatoria $c) => comoRrhhDelPortal($m, fn () => app(EditarConvocatoria::class)
        ->ejecutar($c, ['codigo' => $c->codigo, 'objeto' => 'Objeto corregido.'], $c->version, 'Se corrige el objeto.'))],
    'guardar un puesto' => [fn (Municipalidad $m, Convocatoria $c) => comoRrhhDelPortal($m, fn () => app(GuardarPuesto::class)->ejecutar($c, null, [
        'cargo' => 'Técnico en informática',
        'unidad_organica' => 'Oficina de Tecnologías de la Información',
        'plazas' => 1,
        'remuneracion_centimos' => 250000,
        'lugar_prestacion' => 'Sede central',
        'duracion_contrato' => 'Hasta el 31 de diciembre de 2026',
    ], [['id' => null, 'grupo' => GrupoRequisito::Formacion, 'descripcion' => 'Técnico en computación.']], $c->version, 'Se agrega un puesto.'))],
    'quitar un puesto' => [fn (Municipalidad $m, Convocatoria $c) => comoRrhhDelPortal($m, fn () => app(QuitarPuesto::class)
        ->ejecutar($c, $c->puestos()->orderByDesc('id')->firstOrFail(), $c->version, 'Se quita un puesto.'))],
    'ordenar los puestos' => [fn (Municipalidad $m, Convocatoria $c) => comoRrhhDelPortal($m, fn () => app(OrdenarPuestos::class)
        ->ejecutar($c, $c->puestos()->orderByDesc('id')->pluck('id')->all(), $c->version, 'Se cambia el orden.'))],
    'guardar el cronograma' => [fn (Municipalidad $m, Convocatoria $c) => comoRrhhDelPortal($m, fn () => app(GuardarCronograma::class)
        ->ejecutar($c, ['resultados_finales_en' => $c->resultados_finales_en?->addDay()], $c->version, 'Se mueven los resultados finales.'))],
    'guardar la evaluación' => [fn (Municipalidad $m, Convocatoria $c) => comoRrhhDelPortal($m, fn () => app(GuardarEvaluacion::class)->ejecutar($c, [
        'curricular' => ['peso_porcentaje' => 60, 'puntaje_maximo' => '100.00', 'puntaje_minimo' => '60.00'],
        'entrevista' => ['peso_porcentaje' => 40, 'puntaje_maximo' => '100.00', 'puntaje_minimo' => '60.00'],
    ], ['bonificacion_discapacidad' => true, 'bonificacion_ffaa' => false], $c->version, 'Se corrige la bonificación.'))],
    'verificar un documento' => [function (Municipalidad $m, Convocatoria $c): void {
        $documento = enContextoGlobal(fn (): DocumentoConvocatoria => DocumentoConvocatoria::factory()->de($c)->create(['tipo' => TipoDocumento::FormatoDeclaracion]));
        Storage::disk('archivos')->put($documento->clave, contenidoDePdf());

        dispatch_sync(new VerificarDocumento($c->tenant_id, $documento->id));
    }],
    'suspender la municipalidad' => [fn (Municipalidad $m) => consultarSinAislamiento(fn () => app(SuspenderMunicipalidad::class)->ejecutar($m))],
    'dar de baja la municipalidad' => [fn (Municipalidad $m) => consultarSinAislamiento(fn () => app(DarDeBajaMunicipalidad::class)->ejecutar($m))],
    'reactivar la municipalidad' => [function (Municipalidad $m, Convocatoria $c): void {
        $m->forceFill(['estado' => 'suspendida'])->save();
        calentarPortal($c);

        consultarSinAislamiento(fn () => app(ReactivarMunicipalidad::class)->ejecutar($m));
    }],
    'editar la razón social' => [fn (Municipalidad $m) => test()->actingAs(superAdminConDobleFactor())
        ->patch(route('admin.municipalidades.update', $m), [
            'razon_social' => 'Municipalidad Provincial de Huamanga (nuevo nombre)',
            'ruc' => $m->ruc,
            'ubigeo' => $m->ubigeo,
            'tipo' => $m->tipo->value,
            'plan_id' => $m->plan_id,
            'periodo' => $m->periodo->value,
        ])
        ->assertSessionHasNoErrors()],
]);

test('publicar borra la caché del catálogo después del commit', function () {
    $municipalidad = Municipalidad::factory()->create();
    $borrador = borradorCompleto($municipalidad);
    propsDelPortal(route('portal.index'));

    comoRrhhDelPortal($municipalidad, fn () => app(PublicarConvocatoria::class)->ejecutar($borrador, $borrador->version));

    expect(Cache::has(claveDelIndiceDelPortal()))->toBeFalse()
        ->and(array_column(propsDelPortal(route('portal.index'))['convocatorias']['data'], 'id'))->toBe([$borrador->id]);
});

test('corregir el identificador corto borra la caché del catálogo', function () {
    convocatoriaDelPortal(Municipalidad::factory()->create());
    $sinPublicar = Municipalidad::factory()->create();
    propsDelPortal(route('portal.index'));

    consultarSinAislamiento(fn () => app(CorregirIdentificadorCorto::class)->ejecutar($sinPublicar, 'nuevo-identificador'));

    expect(Cache::has(claveDelIndiceDelPortal()))->toBeFalse();
});

test('un cambio en un borrador no borra la caché del portal', function () {
    $municipalidad = Municipalidad::factory()->create();
    $publicada = convocatoriaDelPortal($municipalidad);
    $borrador = convocatoriaDelPortal($municipalidad, EstadoConvocatoria::Borrador);
    calentarPortal($publicada);

    comoRrhhDelPortal($municipalidad, fn () => app(EditarConvocatoria::class)
        ->ejecutar($borrador, ['codigo' => $borrador->codigo, 'objeto' => 'Otro objeto.'], $borrador->version));

    expect(Cache::has(claveDelIndiceDelPortal()))->toBeTrue();
});

test('la caché se borra solo después de confirmar el cambio', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaParaInvalidar($municipalidad);
    calentarPortal($convocatoria);

    DB::transaction(function () use ($municipalidad, $convocatoria): void {
        comoRrhhDelPortal($municipalidad, fn () => app(EditarConvocatoria::class)
            ->ejecutar($convocatoria, ['codigo' => $convocatoria->codigo, 'objeto' => 'Objeto corregido.'], $convocatoria->version, 'Se corrige el objeto.'));

        expect(Cache::has(claveDelDetalleDelPortal($convocatoria)))->toBeTrue();
    });

    expect(Cache::has(claveDelDetalleDelPortal($convocatoria)))->toBeFalse()
        ->and(propsDelPortal(route('portal.convocatorias.show', [$municipalidad->slug, $convocatoria->id]))['convocatoria']['objeto'])->toBe('Objeto corregido.');
});

test('si la caché falla al borrar, se reporta y la acción termina', function () {
    $municipalidad = Municipalidad::factory()->create();
    $convocatoria = publicadaParaInvalidar($municipalidad);
    Exceptions::fake();
    Cache::extend('falla-al-borrar', fn (): Repository => Cache::repository(new class extends ArrayStore
    {
        public function forget($key)
        {
            throw new RuntimeException('Redis no responde al borrar');
        }
    }));
    config(['cache.stores.falla-al-borrar' => ['driver' => 'falla-al-borrar'], 'cache.default' => 'falla-al-borrar']);

    comoRrhhDelPortal($municipalidad, fn () => app(EditarConvocatoria::class)
        ->ejecutar($convocatoria, ['codigo' => $convocatoria->codigo, 'objeto' => 'Objeto corregido.'], $convocatoria->version, 'Se corrige el objeto.'));

    expect(convocatoriaFresca($convocatoria)?->objeto)->toBe('Objeto corregido.');
    Exceptions::assertReported(RuntimeException::class);
});

test('el servicio del catálogo solo lee: no expone métodos que escriban datos', function () {
    $publicos = collect((new ReflectionClass(CatalogoDeConvocatorias::class))->getMethods(ReflectionMethod::IS_PUBLIC))
        ->reject(fn (ReflectionMethod $metodo): bool => $metodo->isConstructor())
        ->map(fn (ReflectionMethod $metodo): string => $metodo->getName())
        ->sort()
        ->values()
        ->all();

    expect($publicos)->toBe([
        'detalle',
        'documento',
        'indice',
        'invalidarConvocatoria',
        'invalidarMunicipalidad',
        'listar',
        'municipalidad',
        'olvidarDetalle',
        'olvidarIndice',
        'opciones',
    ]);
});
