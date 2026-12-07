<?php

namespace App\Enums;

/**
 * Etapa de la que se genera un acta, se publican resultados y se presentan reclamos (FR-020,
 * FR-025, FR-029). La entrevista solo se publica por separado si RRHH lo decide (FR-034).
 */
enum EtapaDeResultados: string
{
    case Curricular = 'curricular';
    case Entrevista = 'entrevista';
    case Finales = 'finales';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Curricular => 'Evaluación curricular',
            self::Entrevista => 'Entrevista personal',
            self::Finales => 'Resultados finales',
        };
    }
}
