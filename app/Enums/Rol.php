<?php

namespace App\Enums;

enum Rol: string
{
    case SuperAdmin = 'super_admin';
    case Rrhh = 'rrhh';
    case Evaluador = 'evaluador';
    case Postulante = 'postulante';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Súper administrador',
            self::Rrhh => 'Recursos Humanos',
            self::Evaluador => 'Evaluador',
            self::Postulante => 'Postulante',
        };
    }

    public function esPersonal(): bool
    {
        return in_array($this, [self::Rrhh, self::Evaluador], true);
    }
}
