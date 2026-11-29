<?php

namespace App\Enums;

/**
 * Cargo de un miembro del comité de selección (FR-013). Presidente, secretario y vocal son
 * obligatorios para publicar; el representante del área usuaria es opcional.
 */
enum CargoComite: string
{
    case Presidente = 'presidente';
    case Secretario = 'secretario';
    case Vocal = 'vocal';
    case RepresentanteAreaUsuaria = 'representante_area_usuaria';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Presidente => 'Presidente',
            self::Secretario => 'Secretario',
            self::Vocal => 'Vocal',
            self::RepresentanteAreaUsuaria => 'Representante del área usuaria',
        };
    }

    /**
     * @return list<self>
     */
    public static function obligatorios(): array
    {
        return [self::Presidente, self::Secretario, self::Vocal];
    }
}
