<?php

namespace App\Enums;

/**
 * Etapa evaluable de una convocatoria, con su peso y sus puntajes (FR-011).
 */
enum TipoEtapaEvaluacion: string
{
    case Curricular = 'curricular';
    case Entrevista = 'entrevista';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Curricular => 'Evaluación curricular',
            self::Entrevista => 'Entrevista personal',
        };
    }
}
