<?php

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Services\SinPostulaciones;

test('el puerto resuelve al adaptador por defecto, que no reporta postulaciones abiertas', function () {
    $puerto = app(PostulacionesAbiertasDelPostulante::class);

    expect($puerto)->toBeInstanceOf(SinPostulaciones::class)
        ->and($puerto->existe(crearPostulante()))->toBeFalse();
});
