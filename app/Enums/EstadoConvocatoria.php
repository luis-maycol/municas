<?php

namespace App\Enums;

/**
 * Estado guardado de una convocatoria CAS (FR-017). Lo que ve el público sale de
 * `EstadoEfectivo::de()`, que adelanta este estado según el cronograma (R-64).
 */
enum EstadoConvocatoria: string
{
    case Borrador = 'borrador';
    case Publicada = 'publicada';
    case EnPostulacion = 'en_postulacion';
    case Cerrada = 'cerrada';
    case EnEvaluacion = 'en_evaluacion';
    case Finalizada = 'finalizada';
    case Desierta = 'desierta';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Publicada => 'Publicada',
            self::EnPostulacion => 'En postulación',
            self::Cerrada => 'Cerrada',
            self::EnEvaluacion => 'En evaluación',
            self::Finalizada => 'Finalizada',
            self::Desierta => 'Desierta',
            self::Cancelada => 'Cancelada',
        };
    }

    /**
     * Estados de los que ya no se sale.
     */
    public function esFinal(): bool
    {
        return in_array($this, [self::Finalizada, self::Desierta, self::Cancelada], true);
    }

    /**
     * Estados que cuentan para el límite de convocatorias activas del plan (FR-020, R-77).
     */
    public function cuentaParaElLimite(): bool
    {
        return in_array($this, [self::Publicada, self::EnPostulacion, self::Cerrada, self::EnEvaluacion], true);
    }
}
