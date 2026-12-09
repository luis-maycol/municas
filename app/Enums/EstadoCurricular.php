<?php

namespace App\Enums;

/**
 * Estado de la evaluación curricular de una postulación (FR-008): `apta` si todos sus requisitos
 * cumplen, `no_apta` si alguno no cumple, y `sin_evaluar` o `en_curso` mientras falte alguna
 * marca de requisito o de bonificación.
 */
enum EstadoCurricular: string
{
    case SinEvaluar = 'sin_evaluar';
    case EnCurso = 'en_curso';
    case Apta = 'apta';
    case NoApta = 'no_apta';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SinEvaluar => 'Sin evaluar',
            self::EnCurso => 'En curso',
            self::Apta => 'Apta',
            self::NoApta => 'No apta',
        };
    }

    /**
     * Cómo se lee en el acta y en los resultados públicos (FR-025): «Apto» o «No apto».
     */
    public function etiquetaPublica(): string
    {
        return match ($this) {
            self::Apta => 'Apto',
            self::NoApta => 'No apto',
            default => $this->etiqueta(),
        };
    }

    /**
     * Ya tiene resultado: no falta ninguna marca.
     */
    public function estaEvaluada(): bool
    {
        return in_array($this, [self::Apta, self::NoApta], true);
    }
}
