<?php

namespace App\Services;

use OutOfBoundsException;

/**
 * Salida de `CalculadoraDeResultados::calcular()`: un resultado por postulación (ordenado por
 * `postulacion_id`), los empates sin resolver y los puestos desiertos (R-102).
 */
final readonly class ResultadosCalculados
{
    /**
     * @param  array<int, ResultadoDeCalculo>  $resultados  por id de postulación
     * @param  list<array{puesto_id: int, postulaciones: list<int>, cruza_limite: bool}>  $empates
     * @param  list<int>  $desiertos  ids de los puestos sin ganador
     */
    public function __construct(
        public array $resultados,
        public array $empates,
        public array $desiertos,
    ) {}

    public function resultado(int $postulacionId): ResultadoDeCalculo
    {
        return $this->resultados[$postulacionId] ?? throw new OutOfBoundsException("La postulación {$postulacionId} no está en el cálculo.");
    }

    /**
     * Hay un empate sin resolver que cruza el límite de ganadores o de accesitarios: con él no se
     * puede generar el acta de finales.
     */
    public function hayEmpateQueCruzaElLimite(): bool
    {
        foreach ($this->empates as $empate) {
            if ($empate['cruza_limite']) {
                return true;
            }
        }

        return false;
    }
}
