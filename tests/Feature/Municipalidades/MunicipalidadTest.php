<?php

use App\Enums\EstadoMunicipalidad;
use App\Models\Municipalidad;
use App\Models\Plan;
use Illuminate\Database\Eloquent\MassAssignmentException;

test('la fábrica crea una municipalidad activa con RUC válido por módulo 11', function () {
    $municipalidad = Municipalidad::factory()->create();

    $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
    $suma = collect($pesos)->map(fn (int $peso, int $i): int => (int) $municipalidad->ruc[$i] * $peso)->sum();

    expect($municipalidad->ruc)->toMatch('/^20\d{9}$/')
        ->and((int) $municipalidad->ruc[10])->toBe((11 - $suma % 11) % 10)
        ->and($municipalidad->estado)->toBe(EstadoMunicipalidad::Activa)
        ->and($municipalidad->plan)->toBeInstanceOf(Plan::class)
        ->and($municipalidad->plan->municipalidades)->toHaveCount(1);
});

test('solo una municipalidad activa acepta postulaciones', function () {
    expect(Municipalidad::factory()->create()->aceptaPostulaciones())->toBeTrue()
        ->and(Municipalidad::factory()->suspendida()->create()->aceptaPostulaciones())->toBeFalse()
        ->and(Municipalidad::factory()->deBaja()->create()->aceptaPostulaciones())->toBeFalse();
});

test('los métodos de estado reflejan el estado de la municipalidad', function () {
    $suspendida = Municipalidad::factory()->suspendida()->create();
    $deBaja = Municipalidad::factory()->deBaja()->create();

    expect($suspendida->estaSuspendida())->toBeTrue()
        ->and($suspendida->estaActiva())->toBeFalse()
        ->and($suspendida->suspendida_en)->not->toBeNull()
        ->and($deBaja->estaDeBaja())->toBeTrue()
        ->and($deBaja->dada_de_baja_en)->not->toBeNull();
});

test('el slug identifica a la municipalidad en las rutas y no se asigna en masa', function () {
    $municipalidad = Municipalidad::factory()->create();

    expect($municipalidad->getRouteKeyName())->toBe('slug')
        ->and(fn () => $municipalidad->fill(['slug' => 'otro-slug']))->toThrow(MassAssignmentException::class)
        ->and(fn () => $municipalidad->fill(['estado' => EstadoMunicipalidad::DeBaja]))->toThrow(MassAssignmentException::class);
});
