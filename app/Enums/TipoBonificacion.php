<?php

namespace App\Enums;

/**
 * Bonificaciones de ley que el postulante puede declarar si la convocatoria las tiene activas
 * (FR-018): persona con discapacidad (Ley 29973) y licenciado de las Fuerzas Armadas (Ley 29248).
 */
enum TipoBonificacion: string
{
    case Discapacidad = 'discapacidad';
    case Ffaa = 'ffaa';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Discapacidad => 'Persona con discapacidad',
            self::Ffaa => 'Licenciado de las Fuerzas Armadas',
        };
    }
}
