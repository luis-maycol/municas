<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Lo que se sella de una versión enviada (R-86, R-88): el código de la postulación, el número de
 * versión, la hora de la BD del envío y la huella del expediente. Salen de la fila de la
 * versión, nunca de datos actuales de otras tablas.
 */
final readonly class DatosDeConstancia
{
    public function __construct(
        public string $codigo,
        public int $numero,
        public CarbonImmutable $enviadaEn,
        public string $huella,
    ) {}
}
