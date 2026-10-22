<?php

use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Models\Municipalidad;
use App\Services\SinConvocatoriasPublicadas;

test('el puerto resuelve al adaptador por defecto, que no reporta convocatorias publicadas', function () {
    $puerto = app(ConvocatoriasPublicadasDeLaMunicipalidad::class);

    expect($puerto)->toBeInstanceOf(SinConvocatoriasPublicadas::class)
        ->and($puerto->existe(Municipalidad::factory()->create()))->toBeFalse();
});
