<?php

use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Jobs\Concerns\ConTenant;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Aislamiento\Soporte\NotificacionDePrueba;
use Tests\Feature\Aislamiento\Soporte\TrabajoDePrueba;

beforeEach(function () {
    // Las clases de Soporte usan ConTenant: sin el trait, cargarlas sería un error fatal para toda la suite.
    expect(trait_exists(ConTenant::class))->toBeTrue('Falta el trait App\Jobs\Concerns\ConTenant.');

    TrabajoDePrueba::$correosVistos = null;
});

dataset('trabajos_en_cola', [
    'job' => fn (): Closure => fn (?int $tenantId, bool $contextoGlobal = false) => Bus::dispatch(new TrabajoDePrueba($tenantId, $contextoGlobal)),
    'notificación' => fn (): Closure => fn (?int $tenantId, bool $contextoGlobal = false) => Notification::route('mail', 'destino@correo.pe')
        ->notify(new NotificacionDePrueba($tenantId, $contextoGlobal)),
]);

/**
 * Crea una invitación en cada municipalidad (a@… en A y b@… en B) y devuelve ambas municipalidades.
 *
 * @return array{0: Municipalidad, 1: Municipalidad}
 */
function municipalidadesConInvitaciones(): array
{
    $municipalidadA = Municipalidad::factory()->create();
    $municipalidadB = Municipalidad::factory()->create();

    app(MunicipalidadActual::class)->sinAislamiento(function () use ($municipalidadA, $municipalidadB): void {
        Invitacion::factory()->create(['tenant_id' => $municipalidadA->id, 'email' => 'a@correo.pe', 'nombre' => 'Original']);
        Invitacion::factory()->create(['tenant_id' => $municipalidadB->id, 'email' => 'b@correo.pe', 'nombre' => 'Original']);
    });

    return [$municipalidadA, $municipalidadB];
}

/**
 * @return array<string, string>
 */
function nombresDeInvitaciones(): array
{
    return app(MunicipalidadActual::class)->sinAislamiento(
        fn (): array => Invitacion::query()->orderBy('email')->pluck('nombre', 'email')->all(),
    );
}

it('falla con ContextoDeTenantNoDefinidoException y no toca filas si tenantId es nulo sin declarar contextoGlobal', function (Closure $encolar) {
    municipalidadesConInvitaciones();

    expect(fn () => $encolar(null))->toThrow(ContextoDeTenantNoDefinidoException::class)
        ->and(TrabajoDePrueba::$correosVistos)->toBeNull()
        ->and(nombresDeInvitaciones())->toBe(['a@correo.pe' => 'Original', 'b@correo.pe' => 'Original']);
})->with('trabajos_en_cola');

it('con tenantId establece esa municipalidad, solo ve y modifica sus filas y al terminar vuelve a fallar cerrado', function (Closure $encolar) {
    [$municipalidadA] = municipalidadesConInvitaciones();

    $encolar($municipalidadA->id);

    expect(TrabajoDePrueba::$correosVistos)->toBe(['a@correo.pe'])
        ->and(nombresDeInvitaciones())->toBe(['a@correo.pe' => TrabajoDePrueba::MARCA, 'b@correo.pe' => 'Original'])
        ->and(app(MunicipalidadActual::class)->id())->toBeNull()
        ->and(fn () => Invitacion::query()->count())->toThrow(ContextoDeTenantNoDefinidoException::class);
})->with('trabajos_en_cola');

it('con tenantId nulo y contextoGlobal declarado se ejecuta sin excepción en contexto global', function (Closure $encolar) {
    municipalidadesConInvitaciones();

    $encolar(null, true);

    expect(TrabajoDePrueba::$correosVistos)->toBe(['a@correo.pe', 'b@correo.pe'])
        ->and(app(MunicipalidadActual::class)->enContextoGlobal())->toBeFalse()
        ->and(fn () => Invitacion::query()->count())->toThrow(ContextoDeTenantNoDefinidoException::class);
})->with('trabajos_en_cola');

it('un comando de consola que no declara sinAislamiento() falla con la misma excepción', function () {
    municipalidadesConInvitaciones();

    Artisan::command('municas:prueba-sin-contexto', fn () => Invitacion::query()->count());

    expect(fn () => Artisan::call('municas:prueba-sin-contexto'))->toThrow(ContextoDeTenantNoDefinidoException::class);
});
