<?php

use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Database\Factories\UserFactory;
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
