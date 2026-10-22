<?php

use App\Exceptions\ContextoDeTenantNoDefinidoException;
use App\Models\Municipalidad;
use App\Services\MunicipalidadActual;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

beforeEach(function () {
    $this->municipalidadActual = app(MunicipalidadActual::class);
    $this->municipalidadA = Municipalidad::factory()->create();
    $this->municipalidadB = Municipalidad::factory()->create();
});

/**
 * Crea una fila en cada municipalidad dentro de un contexto global declarado.
 *
 * @return array{0: Model, 1: Model}
 */
function filasDeDosMunicipalidades(Closure $crearEn): array
{
    return test()->municipalidadActual->sinAislamiento(fn (): array => [
        $crearEn(test()->municipalidadA),
        $crearEn(test()->municipalidadB),
    ]);
}

/**
 * @param  class-string<Model>  $clase
 */
function contarSinAislamiento(string $clase): int
{
    return test()->municipalidadActual->sinAislamiento(fn (): int => $clase::query()->count());
}

it('lanza la excepción al consultar sin contexto aunque existan filas de dos municipalidades', function (string $clase, Closure $crearEn, Closure $nuevo) {
    [$filaA] = filasDeDosMunicipalidades($crearEn);

    expect(fn () => $clase::query()->get())->toThrow(ContextoDeTenantNoDefinidoException::class)
        ->and(fn () => $clase::query()->count())->toThrow(ContextoDeTenantNoDefinidoException::class)
        ->and(fn () => $clase::query()->find($filaA->getKey()))->toThrow(ContextoDeTenantNoDefinidoException::class)
        ->and(fn () => $clase::query()->exists())->toThrow(ContextoDeTenantNoDefinidoException::class);
})->with('modelos_con_tenant');

it('lanza la excepción al crear sin contexto y no inserta la fila', function (string $clase, Closure $crearEn, Closure $nuevo) {
    filasDeDosMunicipalidades($crearEn);

    $atributos = Arr::only($nuevo()->getAttributes(), (new $clase)->getFillable());

    expect(fn () => $clase::create($atributos))->toThrow(ContextoDeTenantNoDefinidoException::class)
        ->and(contarSinAislamiento($clase))->toBe(2);
})->with('modelos_con_tenant');

it('ve ambas municipalidades solo dentro de sinAislamiento() y vuelve a fallar al salir', function (string $clase, Closure $crearEn, Closure $nuevo) {
    filasDeDosMunicipalidades($crearEn);

    $tenantsVisibles = $this->municipalidadActual->sinAislamiento(
        fn (): array => $clase::query()->pluck('tenant_id')->unique()->sort()->values()->all(),
    );

    expect($tenantsVisibles)->toBe([$this->municipalidadA->id, $this->municipalidadB->id])
        ->and($this->municipalidadActual->enContextoGlobal())->toBeFalse()
        ->and(fn () => $clase::query()->get())->toThrow(ContextoDeTenantNoDefinidoException::class);
})->with('modelos_con_tenant');

it('restaura el contexto aunque el closure de sinAislamiento() lance una excepción', function (string $clase, Closure $crearEn, Closure $nuevo) {
    filasDeDosMunicipalidades($crearEn);

    expect(fn () => $this->municipalidadActual->sinAislamiento(function () use ($clase): never {
        $clase::query()->count();

        throw new RuntimeException('falla dentro del contexto global');
    }))->toThrow(RuntimeException::class, 'falla dentro del contexto global');

    expect($this->municipalidadActual->enContextoGlobal())->toBeFalse()
        ->and(fn () => $clase::query()->count())->toThrow(ContextoDeTenantNoDefinidoException::class);
})->with('modelos_con_tenant');

it('con la municipalidad A establecida solo ve filas de A y asigna tenant_id al crear', function (string $clase, Closure $crearEn, Closure $nuevo) {
    [$filaA, $filaB] = filasDeDosMunicipalidades($crearEn);

    $this->municipalidadActual->establecer($this->municipalidadA);

    expect($clase::query()->pluck('tenant_id')->unique()->values()->all())->toBe([$this->municipalidadA->id])
        ->and($clase::query()->count())->toBe(1)
        ->and($clase::query()->find($filaA->getKey()))->not->toBeNull()
        ->and($clase::query()->find($filaB->getKey()))->toBeNull()
        ->and($clase::query()->whereKey($filaB->getKey())->exists())->toBeFalse();

    $nuevaFila = $nuevo();
    $nuevaFila->save();

    expect($nuevaFila->tenant_id)->toBe($this->municipalidadA->id)
        ->and($clase::query()->count())->toBe(2);
})->with('modelos_con_tenant');
