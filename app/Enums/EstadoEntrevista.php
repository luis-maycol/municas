<?php

namespace App\Enums;

/**
 * Estado de la entrevista de una postulación apta (FR-012, FR-013): `aprobada` si la suma de los
 * cuatro criterios alcanza el mínimo de la convocatoria, `desaprobada` si no, y `no_se_presento`
 * (desaprobada sin puntaje).
 */
enum EstadoEntrevista: string
{
    case Pendiente = 'pendiente';
    case Aprobada = 'aprobada';
    case Desaprobada = 'desaprobada';
    case NoSePresento = 'no_se_presento';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Aprobada => 'Aprobada',
            self::Desaprobada => 'Desaprobada',
            self::NoSePresento => 'No se presentó',
        };
    }

    /**
     * Ya se registró la entrevista, con o sin puntaje.
     */
    public function estaRegistrada(): bool
    {
        return $this !== self::Pendiente;
    }
}
