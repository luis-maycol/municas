<?php

namespace App\Services;

use App\Enums\CondicionFinal;

/**
 * Resultado calculado de una postulación (R-102), en centésimas. `total`, `bonificaciones` y
 * `final` son nulos si no aprobó la entrevista; `ordenMerito`, también si no es apta o no se
 * presentó. `empatado` marca a quienes siguen empatados sin una prioridad del comité (FR-017).
 */
final readonly class ResultadoDeCalculo
{
    /**
     * @param  array<string, int>  $bonificaciones  puntos de cada bonificación aplicada, por tipo
     */
    public function __construct(
        public int $postulacionId,
        public int $puestoId,
        public CondicionFinal $condicion,
        public ?int $curricular,
        public ?int $entrevista,
        public ?int $total,
        public array $bonificaciones,
        public ?int $final,
        public ?int $ordenMerito,
        public bool $empatado,
    ) {}
}
