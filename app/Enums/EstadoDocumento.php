<?php

namespace App\Enums;

/**
 * Estado de un documento: `pendiente` hasta que `VerificarDocumento` comprueba que es un PDF
 * real de hasta 10 MB y guarda su huella (FR-015, R-67).
 */
enum EstadoDocumento: string
{
    case Pendiente = 'pendiente';
    case Verificado = 'verificado';
    case Rechazado = 'rechazado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'En verificación',
            self::Verificado => 'Verificado',
            self::Rechazado => 'Rechazado',
        };
    }
}
