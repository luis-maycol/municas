<?php

namespace App\Enums;

/**
 * Estado de un reclamo (FR-031): `presentado` hasta que el comité lo resuelve, una sola vez, como
 * `fundado` o `infundado`.
 */
enum EstadoReclamo: string
{
    case Presentado = 'presentado';
    case Fundado = 'fundado';
    case Infundado = 'infundado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Presentado => 'Presentado',
            self::Fundado => 'Fundado',
            self::Infundado => 'Infundado',
        };
    }
}
