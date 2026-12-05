<?php

namespace App\Enums;

/**
 * Estado de un sustento en PDF (FR-015, R-87): `pendiente` mientras el navegador lo sube,
 * `subido` cuando confirma la subida y `verificado` o `rechazado` según `VerificarSustento`.
 */
enum EstadoSustento: string
{
    case Pendiente = 'pendiente';
    case Subido = 'subido';
    case Verificado = 'verificado';
    case Rechazado = 'rechazado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Subiendo',
            self::Subido => 'En verificación',
            self::Verificado => 'Verificado',
            self::Rechazado => 'Rechazado',
        };
    }
}
