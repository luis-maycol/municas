<?php

use App\Actions\Planes\EliminarPlan;
use App\Actions\Planes\GuardarPlan;
use App\Models\Plan;
use App\Services\CatalogoDePlanes;
use Database\Seeders\PlanSeeder;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

// Rojo esperado hasta T256: caché del catálogo (T254), su uso en la landing (T255) y la
// invalidación después del commit (T256) (FR-040 a FR-043, R-53).

beforeEach(function () {
    config(['municas.cache_planes' => true]);
});

/**
 * Básico y Estándar (recomendado), visibles y en orden.
 *
 * @return array{0: Plan, 1: Plan}
 */
function planesDelCatalogo(): array
{
    return [
        Plan::factory()->conPrecios(29000, 83000, 290000)->create(['nombre' => 'Básico', 'orden' => 1]),
        Plan::factory()->conPrecios(59000, 168000, 590000)->recomendado()->create(['nombre' => 'Estándar', 'orden' => 2]),
    ];
}

/**
 * Planes que recibe la landing en una carga nueva.
 *
 * @return list<array<string, mixed>>
 */
function planesDeLaLandingEnCache(): array
{
    return propsDeInertia(test()->get(route('home'))->assertOk())['planes'];
}

/**
 * Catálogo leído directo de MySQL, sin pasar por la landing ni la caché.
 *
 * @return list<array<string, mixed>>
 */
function catalogoEnLaBaseDeDatos(): array
{
    return app(CatalogoDePlanes::class)->visibles();
}

/**
 * Guarda `$plan` con GuardarPlan, como el panel del Súper Admin (contexto global declarado y
 * la versión leída), cambiando solo los campos de `$cambios`.
 *
 * @param  array<string, mixed>  $cambios
 */
function guardarPlanCon(Plan $plan, array $cambios): void
{
    $plan->refresh();

    /** @var array{nombre: string, descripcion: string, max_convocatorias_activas: int, max_usuarios: int, max_almacenamiento_mb: int, precio_mensual_centimos: int, precio_trimestral_centimos: int, precio_anual_centimos: int, visible?: bool, recomendado?: bool, orden?: int} $datos */
    $datos = [...$plan->only([
        'nombre', 'descripcion', 'max_convocatorias_activas', 'max_usuarios', 'max_almacenamiento_mb',
        'precio_mensual_centimos', 'precio_trimestral_centimos', 'precio_anual_centimos',
        'visible', 'recomendado', 'orden',
    ]), ...$cambios];

    consultarSinAislamiento(fn (): Plan => app(GuardarPlan::class)->ejecutar($datos, $plan, $plan->version));
}

/**
 * Crea un plan visible con GuardarPlan, como el panel del Súper Admin.
 */
function crearPlanDelCatalogo(): void
{
    consultarSinAislamiento(fn (): Plan => app(GuardarPlan::class)->ejecutar([
        'nombre' => 'Provincial',
        'descripcion' => 'Provinciales y distritales grandes.',
        'max_convocatorias_activas' => 15,
        'max_usuarios' => 50,
        'max_almacenamiento_mb' => 20480,
        'precio_mensual_centimos' => 119000,
        'precio_trimestral_centimos' => 339000,
        'precio_anual_centimos' => 1190000,
    ]));
}

/**
 * Consultas a la tabla `planes` mientras se ejecuta `$accion`.
 */
function consultasAPlanesDurante(Closure $accion): int
{
    $total = 0;
    $escuchando = true;

    DB::listen(function (QueryExecuted $consulta) use (&$total, &$escuchando): void {
        if ($escuchando && str_contains($consulta->sql, '`planes`')) {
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
function usarCacheQueFallaEn(string $operacion): void
{
    Cache::extend('falla', fn (): Repository => Cache::repository(new class($operacion) extends ArrayStore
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

    config(['cache.stores.falla' => ['driver' => 'falla'], 'cache.default' => 'falla']);
}

test('la segunda carga de la landing no consulta los planes', function () {
    planesDelCatalogo();

    $primera = consultasAPlanesDurante(fn () => planesDeLaLandingEnCache());
    $segunda = consultasAPlanesDurante(fn () => planesDeLaLandingEnCache());

    expect($primera)->toBeGreaterThan(0)
        ->and($segunda)->toBe(0);
});

test('un cambio del catálogo se ve en la siguiente carga de la landing', function (Closure $cambiar) {
    [$basico] = planesDelCatalogo();
    $antes = planesDeLaLandingEnCache();

    $cambiar($basico);

    $despues = planesDeLaLandingEnCache();
    expect($despues)->not->toBe($antes)
        ->and($despues)->toBe(catalogoEnLaBaseDeDatos());
})->with([
    'crear' => [fn () => crearPlanDelCatalogo()],
    'editar el precio' => [fn (Plan $basico) => guardarPlanCon($basico, ['precio_mensual_centimos' => 31000])],
    'ocultar' => [fn (Plan $basico) => guardarPlanCon($basico, ['visible' => false])],
    'reordenar' => [fn (Plan $basico) => guardarPlanCon($basico, ['orden' => 9])],
    'marcar como recomendado' => [fn (Plan $basico) => guardarPlanCon($basico, ['recomendado' => true])],
    'eliminar' => [fn (Plan $basico) => consultarSinAislamiento(fn () => app(EliminarPlan::class)->ejecutar($basico))],
    'cargar los planes iniciales' => [fn () => app(PlanSeeder::class)->run()],
]);

test('la caché se invalida solo después de confirmar el cambio', function () {
    [$basico] = planesDelCatalogo();
    $antes = planesDeLaLandingEnCache();

    DB::transaction(function () use ($basico, $antes): void {
        guardarPlanCon($basico, ['precio_mensual_centimos' => 31000]);

        expect(planesDeLaLandingEnCache())->toBe($antes);
    });

    expect(planesDeLaLandingEnCache())->not->toBe($antes)
        ->and(planesDeLaLandingEnCache())->toBe(catalogoEnLaBaseDeDatos());
});

test('si la caché falla, la landing responde 200 con los planes de MySQL y reporta el error', function (string $operacion) {
    planesDelCatalogo();
    Exceptions::fake();
    usarCacheQueFallaEn($operacion);

    $planes = planesDeLaLandingEnCache();

    expect($planes)->toBe(catalogoEnLaBaseDeDatos());
    Exceptions::assertReported(RuntimeException::class);
})->with(['al leer' => 'get', 'al guardar' => 'put']);

test('con el interruptor apagado la landing no usa la caché', function () {
    config(['municas.cache_planes' => false]);
    [$basico] = planesDelCatalogo();
    planesDeLaLandingEnCache();

    $consultas = consultasAPlanesDurante(fn () => planesDeLaLandingEnCache());

    expect($consultas)->toBeGreaterThan(0);
});

test('«Mi plan» no usa la caché del catálogo', function () {
    [$basico] = planesDelCatalogo();
    [$municipalidad, $rrhh] = municipalidadEnPlan($basico);
    planesDeLaLandingEnCache();
    Plan::query()->whereKey($basico->id)->update(['nombre' => 'Básico 2027']);

    $planesDeMiPlan = propsDeInertia($this->actingAs($rrhh)->get(route('rrhh.plan.show', $municipalidad)))['planes'];

    expect(array_column($planesDeMiPlan, 'nombre'))->toContain('Básico 2027')
        ->and(array_column(planesDeLaLandingEnCache(), 'nombre'))->not->toContain('Básico 2027');
});
