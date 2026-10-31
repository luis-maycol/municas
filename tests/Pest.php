<?php

use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\Postulante;
use App\Models\User;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Arch', 'Unit');

/*
| Las pruebas de migraciones hacen rollback y vuelven a migrar: en MySQL cada cambio de
| esquema confirma la transacción, así que RefreshDatabase no podría deshacerlo.
*/
pest()->extend(TestCase::class)
    ->use(DatabaseMigrations::class)
    ->in('Migraciones');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Crea una cuenta global (postulante por defecto, o super_admin con su estado) dentro de un
 * contexto global declarado: sin municipalidad actual, BelongsToTenant falla cerrado (R-03).
 * Se recarga desde la BD para tener todas las columnas, como el usuario que lee `usuario.activo`.
 */
function crearUsuarioGlobal(?UserFactory $factory = null): User
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): User => ($factory ?? User::factory())->create()->refresh(),
    );
}

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeAltaDeMunicipalidad(array $cambios = []): array
{
    $modelo = Municipalidad::factory()->make();

    return [
        'razon_social' => 'Municipalidad Provincial de Huamanga',
        'ruc' => $modelo->ruc,
        'ubigeo' => '050101',
        'tipo' => 'provincial',
        'slug' => 'huamanga',
        'plan_id' => Plan::factory()->create()->id,
        'admin_nombre' => 'Rosa Huaman',
        'admin_email' => 'rosa.huaman@muni-huamanga.pe',
        ...$cambios,
    ];
}

function superAdminConDobleFactor(): User
{
    return crearUsuarioGlobal(User::factory()->superAdmin()->conDobleFactor());
}

/**
 * Consulta sin aislamiento como al terminar una petición: el servicio `scoped`
 * MunicipalidadActual puede conservar el tenant que fijó la última petición de la prueba.
 *
 * @template TResultado
 *
 * @param  Closure(): TResultado  $consulta
 * @return TResultado
 */
function consultarSinAislamiento(Closure $consulta): mixed
{
    app(MunicipalidadActual::class)->limpiar();

    return app(MunicipalidadActual::class)->sinAislamiento($consulta);
}

/**
 * Postulante con su cuenta global (rol postulante, `tenant_id` nulo). Postulante no usa
 * BelongsToTenant; solo su `User` necesita el contexto global para crearse.
 *
 * @param  array<string, mixed>  $datos
 */
function crearPostulante(?UserFactory $usuario = null, array $datos = []): Postulante
{
    $cuenta = crearUsuarioGlobal(($usuario ?? User::factory())->postulante());

    // La relación queda cargada: leerla después, fuera de un contexto, fallaría cerrado.
    return Postulante::factory()->for($cuenta)->create($datos)->refresh()->setRelation('user', $cuenta);
}

/**
 * Datos válidos del formulario público de registro de ciudadanos (FR-010, FR-010f).
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosDeRegistro(array $cambios = []): array
{
    return [
        'dni' => '45678912',
        'nombres' => 'María Quispe Huamán',
        'fecha_nacimiento' => app(RelojDeBaseDeDatos::class)->ahora()->subYears(30)->toDateString(),
        'email' => 'maria.quispe@correo.pe',
        'celular' => '987654321',
        'password' => 'clave-segura-2026',
        'password_confirmation' => 'clave-segura-2026',
        'acepta_politica' => '1',
        ...$cambios,
    ];
}
