<?php

namespace App\Enums;

/**
 * Los cuatro criterios fijos de la entrevista, que valen lo mismo (FR-011). El valor es el
 * nombre del campo del formulario; `columna()`, el de la tabla `evaluaciones`.
 */
enum CriterioEntrevista: string
{
    case Experiencia = 'experiencia';
    case ConocimientoDelPuesto = 'conocimiento';
    case CulturaGeneral = 'cultura';
    case Razonamiento = 'razonamiento';

    public function columna(): string
    {
        return "entrevista_{$this->value}";
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Experiencia => 'Experiencia',
            self::ConocimientoDelPuesto => 'Conocimiento del puesto',
            self::CulturaGeneral => 'Cultura general',
            self::Razonamiento => 'Razonamiento',
        };
    }
}
