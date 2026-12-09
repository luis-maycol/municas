<?php

namespace App\Services;

/**
 * Una postulación evaluada, como la recibe `CalculadoraDeResultados` (R-102). La entrevista va
 * en centésimas (la suma de sus cuatro criterios) y es nula solo si no es apta o no se presentó.
 */
final readonly class EntradaDeCalculo
{
    public function __construct(
        public int $postulacionId,
        public int $puestoId,
        public bool $apta,
        public ?int $entrevista,
        public bool $noSePresento,
        public bool $discapacidadAceptada,
        public bool $ffaaAceptada,
        public ?int $prioridadDesempate,
    ) {}
}
