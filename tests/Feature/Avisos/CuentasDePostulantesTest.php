<?php

use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\CuentasDePostulantes;
use App\Services\MunicipalidadActual;
use Illuminate\Support\Facades\DB;

// Lector de las cuentas de los postulantes para los avisos (R-130): la cuenta es global
// (`tenant_id` nulo), así que con la municipalidad fijada el Global Scope de User la ocultaría.
// Solo acepta postulaciones de la municipalidad actual y la restaura aunque la lectura falle.

beforeEach(function () {
    $this->municipalidad = Municipalidad::factory()->create();
    $this->postulaciones = enContextoGlobal(fn (): array => Postulacion::factory()->enviada()->count(2)->create(['tenant_id' => $this->municipalidad->id])->all());
    // postulacion_id => user_id, leído antes de fijar la municipalidad (los helpers la limpian).
    $this->cuentasEsperadas = consultarSinAislamiento(fn (): array => collect($this->postulaciones)
        ->mapWithKeys(fn (Postulacion $postulacion): array => [$postulacion->id => $postulacion->postulante()->firstOrFail()->user_id])
        ->all());
});

/**
 * Fija la municipalidad de la prueba como lo hace el middleware `municipalidad` o ConTenant.
 */
function fijarLaMunicipalidad(): void
{
    app(MunicipalidadActual::class)->establecer(test()->municipalidad);
}

test('con la municipalidad fijada devuelve la cuenta de cada postulación y deja la municipalidad como estaba', function () {
    fijarLaMunicipalidad();
    $leidas = Postulacion::query()->whereKey(array_keys($this->cuentasEsperadas))->get();

    $cuentas = app(CuentasDePostulantes::class)->dePostulaciones($leidas);

    expect(array_keys($cuentas))->toEqualCanonicalizing(array_keys($this->cuentasEsperadas));

    foreach ($this->cuentasEsperadas as $postulacionId => $userId) {
        expect($cuentas[$postulacionId])->toBeInstanceOf(User::class)
            ->and($cuentas[$postulacionId]->id)->toBe($userId)
            ->and($cuentas[$postulacionId]->tenant_id)->toBeNull();
    }

    expect(app(MunicipalidadActual::class)->id())->toBe($this->municipalidad->id)
        ->and(app(MunicipalidadActual::class)->enContextoGlobal())->toBeFalse()
        ->and(app(CuentasDePostulantes::class)->cuentaDe($leidas->first())?->id)->toBe($this->cuentasEsperadas[$leidas->first()->id]);
});

test('rechaza postulaciones de otra municipalidad o sin municipalidad fijada', function () {
    $ajena = enContextoGlobal(fn (): Postulacion => Postulacion::factory()->enviada()->create(['tenant_id' => Municipalidad::factory()->create()->id]));
    fijarLaMunicipalidad();

    expect(fn () => app(CuentasDePostulantes::class)->dePostulaciones([$ajena]))->toThrow(LogicException::class);

    app(MunicipalidadActual::class)->limpiar();

    expect(fn () => app(CuentasDePostulantes::class)->dePostulaciones([$this->postulaciones[0]]))->toThrow(LogicException::class);
});

test('si la lectura falla, la municipalidad se restaura igual', function () {
    fijarLaMunicipalidad();
    $postulacion = Postulacion::query()->findOrFail($this->postulaciones[0]->id);
    DB::connection()->beforeExecuting(function (string $sql): void {
        if (str_contains($sql, 'from `postulantes`')) {
            throw new RuntimeException('La BD no respondió.');
        }
    });

    expect(fn () => app(CuentasDePostulantes::class)->cuentaDe($postulacion))->toThrow(RuntimeException::class, 'La BD no respondió.');

    expect(app(MunicipalidadActual::class)->id())->toBe($this->municipalidad->id)
        ->and(app(MunicipalidadActual::class)->enContextoGlobal())->toBeFalse();
});

test('omite las cuentas anonimizadas o sin correo', function () {
    $postulacion = $this->postulaciones[0];
    enContextoGlobal(fn () => User::query()->whereKey($this->cuentasEsperadas[$postulacion->id])->update(['email' => null, 'anonimizado_en' => horaDeLaBd()->format('Y-m-d H:i:s')]));
    fijarLaMunicipalidad();

    expect(app(CuentasDePostulantes::class)->cuentaDe($postulacion))->toBeNull()
        ->and(app(CuentasDePostulantes::class)->cuentaDe($this->postulaciones[1]))->not->toBeNull();
});
