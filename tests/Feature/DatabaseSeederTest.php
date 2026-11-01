<?php

use App\Enums\Rol;
use App\Models\Plan;
use App\Models\Postulante;
use App\Models\User;
use App\Services\MunicipalidadActual;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Cuentas de usuario de toda la plataforma, leídas en contexto global (User usa BelongsToTenant).
 *
 * @return list<string>
 */
function correosDeUsuarios(): array
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): array => User::query()->orderBy('email')->pluck('email')->all(),
    );
}

test('en producción el seeder solo crea los planes, aunque haya contraseña de prueba', function () {
    app()->detectEnvironment(fn (): string => 'production');
    config(['municas.contrasena_de_prueba' => 'clave-local-de-prueba']);

    // En producción db:seed pide confirmación; el despliegue lo ejecuta con --force.
    $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

    expect(Plan::query()->count())->toBe(3)
        ->and(correosDeUsuarios())->toBe([])
        ->and(Postulante::query()->count())->toBe(0);
});

test('en local el seeder crea un postulante completo con la contraseña del entorno y es idempotente', function () {
    app()->detectEnvironment(fn (): string => 'local');
    config(['municas.contrasena_de_prueba' => 'clave-local-de-prueba']);

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $cuenta = app(MunicipalidadActual::class)->sinAislamiento(
        fn (): User => User::query()->where('email', DatabaseSeeder::CORREO_POSTULANTE_DE_PRUEBA)->sole(),
    );
    $postulante = Postulante::query()->sole();

    expect(correosDeUsuarios())->toBe([DatabaseSeeder::CORREO_POSTULANTE_DE_PRUEBA])
        ->and($cuenta->rol)->toBe(Rol::Postulante)
        ->and($cuenta->tenant_id)->toBeNull()
        ->and($cuenta->email_verified_at)->not->toBeNull()
        ->and(Hash::check('clave-local-de-prueba', $cuenta->password))->toBeTrue()
        ->and(Hash::check('password', $cuenta->password))->toBeFalse()
        ->and($postulante->user_id)->toBe($cuenta->id)
        ->and($postulante->dni)->toBe(DatabaseSeeder::DNI_DE_PRUEBA)
        ->and($postulante->politica_version)->toBe(config('municas.politica_privacidad_version'))
        ->and($postulante->politica_aceptada_en)->not->toBeNull();
});

test('en local sin contraseña de prueba válida el seeder no crea usuarios', function (?string $contrasena) {
    app()->detectEnvironment(fn (): string => 'local');
    config(['municas.contrasena_de_prueba' => $contrasena]);

    $this->seed(DatabaseSeeder::class);

    expect(Plan::query()->count())->toBe(3)
        ->and(correosDeUsuarios())->toBe([]);
})->with([
    'sin definir' => null,
    'demasiado corta' => 'password',
]);
