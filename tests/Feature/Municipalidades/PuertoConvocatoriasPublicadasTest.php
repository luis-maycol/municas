<?php

use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Services\ConvocatoriasPublicadasEnLaBd;

test('el puerto resuelve al adaptador de la BD: cuenta solo las convocatorias que alguna vez se publicaron', function () {
    $puerto = app(ConvocatoriasPublicadasDeLaMunicipalidad::class);
    $sinPublicar = Municipalidad::factory()->create();
    $conPublicada = Municipalidad::factory()->create();
    $conCancelada = Municipalidad::factory()->create();

    enContextoGlobal(function () use ($sinPublicar, $conPublicada, $conCancelada): void {
        Convocatoria::factory()->create(['tenant_id' => $sinPublicar->id]);
        Convocatoria::factory()->publicada()->create(['tenant_id' => $conPublicada->id]);
        Convocatoria::factory()->cancelada()->create(['tenant_id' => $conCancelada->id]);
    });

    expect($puerto)->toBeInstanceOf(ConvocatoriasPublicadasEnLaBd::class)
        ->and(enContextoGlobal(fn (): bool => $puerto->existe($sinPublicar)))->toBeFalse()
        ->and(enContextoGlobal(fn (): bool => $puerto->existe($conPublicada)))->toBeTrue()
        ->and(enContextoGlobal(fn (): bool => $puerto->existe($conCancelada)))->toBeTrue();
});
