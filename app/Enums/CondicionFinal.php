<?php

namespace App\Enums;

/**
 * Condición de una postulación en los resultados finales (FR-018). Solo los tres primeros tienen
 * orden de mérito.
 */
enum CondicionFinal: string
{
    case Ganador = 'ganador';
    case Accesitario = 'accesitario';
    case AprobadoNoSeleccionado = 'aprobado_no_seleccionado';
    case Desaprobado = 'desaprobado';
    case NoSePresento = 'no_se_presento';
    case NoApto = 'no_apto';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Ganador => 'Ganador',
            self::Accesitario => 'Accesitario',
            self::AprobadoNoSeleccionado => 'Aprobado no seleccionado',
            self::Desaprobado => 'Desaprobado en la entrevista',
            self::NoSePresento => 'No se presentó',
            self::NoApto => 'No apto',
        };
    }

    /**
     * Aprobó la entrevista y por eso entra al orden de mérito.
     */
    public function tieneOrdenDeMerito(): bool
    {
        return in_array($this, [self::Ganador, self::Accesitario, self::AprobadoNoSeleccionado], true);
    }
}
