<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Días hábiles de la difusión en Talento Perú (FR-009, R-81): de lunes a viernes en hora de
 * Lima, con ambos días incluidos y sin descontar feriados. El último día es el del último
 * instante incluido, `fin` menos un segundo (R-63: un fin ingresado 23:59 se guarda como las
 * 00:00 del día siguiente). Es puro y sin consultas.
 */
class DiasHabiles
{
    private const string ZONA = 'America/Lima';

    public function entre(CarbonImmutable $inicio, CarbonImmutable $fin): int
    {
        if ($fin->lessThanOrEqualTo($inicio)) {
            return 0;
        }

        $dia = $inicio->setTimezone(self::ZONA)->startOfDay();
        $ultimo = $fin->subSecond()->setTimezone(self::ZONA)->startOfDay();
        $habiles = 0;

        while ($dia->lessThanOrEqualTo($ultimo)) {
            if (! $dia->isWeekend()) {
                $habiles++;
            }

            $dia = $dia->addDay();
        }

        return $habiles;
    }

    /**
     * Días hábiles que faltan para el mínimo de `municas.difusion_minima_dias_habiles`.
     */
    public function faltan(CarbonImmutable $inicio, CarbonImmutable $fin): int
    {
        return max(0, $this->minimo() - $this->entre($inicio, $fin));
    }

    public function minimo(): int
    {
        return (int) config('municas.difusion_minima_dias_habiles');
    }
}
