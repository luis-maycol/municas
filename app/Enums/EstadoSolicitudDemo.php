<?php

namespace App\Enums;

enum EstadoSolicitudDemo: string
{
    case Pendiente = 'pendiente';
    case Atendida = 'atendida';
    case Descartada = 'descartada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Atendida => 'Atendida',
            self::Descartada => 'Descartada',
        };
    }
}
