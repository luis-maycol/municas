<?php

namespace App\Enums;

/**
 * Estado de una postulación (R-85): `borrador` mientras nunca se envió, `enviada` con una versión
 * vigente y `retirada` cuando el postulante la retira antes del cierre. El estado de la
 * convocatoria se muestra aparte, como estado efectivo (R-64).
 */
enum EstadoPostulacion: string
{
    case Borrador = 'borrador';
    case Enviada = 'enviada';
    case Retirada = 'retirada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Enviada => 'Enviada',
            self::Retirada => 'Retirada',
        };
    }
}
