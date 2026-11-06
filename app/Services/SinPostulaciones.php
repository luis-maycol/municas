<?php

namespace App\Services;

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Contracts\PostulacionesDelPeriodo;
use App\Models\Postulante;
use Carbon\CarbonImmutable;

/**
 * Adaptador por defecto de los puertos de postulaciones: aún no existe la feature de
 * postulaciones, así que ningún postulante tiene postulaciones abiertas y ningún periodo
 * tiene postulaciones enviadas.
 */
class SinPostulaciones implements PostulacionesAbiertasDelPostulante, PostulacionesDelPeriodo
{
    public function existe(Postulante $postulante): bool
    {
        return false;
    }

    public function contar(CarbonImmutable $desde, CarbonImmutable $hasta): int
    {
        return 0;
    }
}
