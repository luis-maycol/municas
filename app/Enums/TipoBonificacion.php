<?php

namespace App\Enums;

use App\Models\Convocatoria;

/**
 * Bonificaciones de ley que el postulante puede declarar si la convocatoria las tiene activas
 * (FR-018): persona con discapacidad (Ley 29973) y licenciado de las Fuerzas Armadas (Ley 29248).
 */
enum TipoBonificacion: string
{
    case Discapacidad = 'discapacidad';
    case Ffaa = 'ffaa';

    /**
     * Las que la convocatoria tiene activas, en el orden de los casos.
     *
     * @return list<self>
     */
    public static function activasEn(Convocatoria $convocatoria): array
    {
        return array_values(array_filter(self::cases(), fn (self $tipo): bool => match ($tipo) {
            self::Discapacidad => $convocatoria->bonificacion_discapacidad,
            self::Ffaa => $convocatoria->bonificacion_ffaa,
        }));
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Discapacidad => 'Persona con discapacidad',
            self::Ffaa => 'Licenciado de las Fuerzas Armadas',
        };
    }
}
