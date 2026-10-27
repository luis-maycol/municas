<?php

namespace App\Enums;

enum TipoMunicipalidad: string
{
    case Provincial = 'provincial';
    case Distrital = 'distrital';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Provincial => 'Provincial',
            self::Distrital => 'Distrital',
        };
    }
}
