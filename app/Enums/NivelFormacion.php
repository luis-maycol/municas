<?php

namespace App\Enums;

enum NivelFormacion: string
{
    case Secundaria = 'secundaria';
    case Tecnico = 'tecnico';
    case Universitario = 'universitario';
    case Maestria = 'maestria';
    case Doctorado = 'doctorado';
    case Otro = 'otro';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Secundaria => 'Secundaria',
            self::Tecnico => 'Técnico',
            self::Universitario => 'Universitario',
            self::Maestria => 'Maestría',
            self::Doctorado => 'Doctorado',
            self::Otro => 'Otro',
        };
    }
}
