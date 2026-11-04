<?php

namespace App\Contracts;

use Carbon\CarbonImmutable;

/**
 * Puerto que cuenta las postulaciones enviadas en el intervalo semiabierto [desde, hasta),
 * ambos en UTC. Lo usa el resumen del Súper Admin para las postulaciones del mes (FR-033,
 * FR-036, R-29).
 */
interface PostulacionesDelPeriodo
{
    public function contar(CarbonImmutable $desde, CarbonImmutable $hasta): int;
}
