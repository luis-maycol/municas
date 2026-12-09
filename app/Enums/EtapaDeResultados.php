<?php

namespace App\Enums;

/**
 * Etapa de la que se genera un acta, se publican resultados y se presentan reclamos (FR-020,
 * FR-025, FR-029). La entrevista solo se publica por separado si RRHH lo decide (FR-034).
 */
enum EtapaDeResultados: string
{
    case Curricular = 'curricular';
    case Entrevista = 'entrevista';
    case Finales = 'finales';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Curricular => 'Evaluación curricular',
            self::Entrevista => 'Entrevista personal',
            self::Finales => 'Resultados finales',
        };
    }

    /**
     * La etapa en una frase de reclamos: «de la evaluación curricular», «de la entrevista
     * personal», «de los resultados finales».
     */
    public function deLaEtapa(): string
    {
        return match ($this) {
            self::Curricular => 'de la evaluación curricular',
            self::Entrevista => 'de la entrevista personal',
            self::Finales => 'de los resultados finales',
        };
    }

    /**
     * Cómo se lee en pantalla el `resultado` guardado de esta etapa: «Apto» o «No apto» en la
     * curricular; en los finales, la condición («Ganador», «Accesitario»…); en las demás etapas, el
     * valor con la primera letra en mayúscula.
     */
    public function etiquetaDelResultado(string $resultado): string
    {
        return match ($this) {
            self::Curricular => (EstadoCurricular::tryFrom($resultado) ?? EstadoCurricular::SinEvaluar)->etiquetaPublica(),
            self::Finales => CondicionFinal::tryFrom($resultado)?->etiqueta() ?? ucfirst(str_replace('_', ' ', $resultado)),
            default => ucfirst(str_replace('_', ' ', $resultado)),
        };
    }
}
