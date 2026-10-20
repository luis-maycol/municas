<?php

namespace App\Enums;

enum EstadoMunicipalidad: string
{
    case Activa = 'activa';
    case Suspendida = 'suspendida';
    case DeBaja = 'de_baja';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Activa => 'Activa',
            self::Suspendida => 'Suspendida',
            self::DeBaja => 'De baja',
        };
    }
}
