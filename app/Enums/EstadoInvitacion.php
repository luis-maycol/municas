<?php

namespace App\Enums;

enum EstadoInvitacion: string
{
    case Pendiente = 'pendiente';
    case Usada = 'usada';
    case Reemplazada = 'reemplazada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente',
            self::Usada => 'Usada',
            self::Reemplazada => 'Reemplazada',
        };
    }
}
