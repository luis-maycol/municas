<?php

namespace App\Services;

use App\Models\Convocatoria;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Conversión del cronograma entre el formulario y la BD (FR-008, FR-010, R-63). RRHH escribe
 * fecha y hora de Lima (`AAAA-MM-DDTHH:MM`); se guarda en UTC. En los seis fines de plazo
 * escribe el último minuto incluido y se guarda el minuto siguiente (23:59 ⇒ 00:00 del día
 * siguiente); al editar se resta para que el campo muestre lo que escribió.
 */
class CronogramaDeLima
{
    public const string FORMATO = 'Y-m-d\TH:i';

    private const string ZONA = 'America/Lima';

    /**
     * Instante UTC de lo que escribió RRHH; `null` si el valor no tiene el formato.
     */
    public function aUtc(string $campo, string $valor): ?CarbonImmutable
    {
        try {
            $instante = CarbonImmutable::createFromFormat('!'.self::FORMATO, $valor, self::ZONA);
        } catch (InvalidFormatException) {
            return null;
        }

        if ($instante === null || $instante->format(self::FORMATO) !== $valor) {
            return null;
        }

        $instante = $instante->utc();

        return $this->esFinDePlazo($campo) ? $instante->addMinute() : $instante;
    }

    /**
     * Lo que el formulario debe mostrar para una columna guardada en UTC.
     */
    public function paraFormulario(string $campo, ?CarbonImmutable $instante): ?string
    {
        if ($instante === null) {
            return null;
        }

        $local = $instante->setTimezone(self::ZONA);

        return ($this->esFinDePlazo($campo) ? $local->subMinute() : $local)->format(self::FORMATO);
    }

    /**
     * Las 14 fechas del cronograma como las muestra el formulario.
     *
     * @return array<string, string|null>
     */
    public function formulario(Convocatoria $convocatoria): array
    {
        $valores = [];

        foreach (Convocatoria::CRONOGRAMA as $campo) {
            $instante = $convocatoria->getAttribute($campo);
            $valores[$campo] = $this->paraFormulario($campo, $instante instanceof CarbonImmutable ? $instante : null);
        }

        return $valores;
    }

    /**
     * Fin de plazo para leer, como `finDePlazo()` de resources/js/lib/fecha.ts (R-63): la BD
     * guarda el minuto siguiente al último incluido, así que se muestra el segundo anterior.
     * `2026-12-11 05:00 UTC` da «10 de diciembre de 2026, hasta las 23:59:59». Lo usan los
     * comunicados de prórroga.
     */
    public function finDePlazo(CarbonImmutable $instante): string
    {
        $ultimoSegundo = $instante->setTimezone(self::ZONA)->subSecond()->settings(['locale' => 'es']);

        return $ultimoSegundo->translatedFormat('j \d\e F \d\e Y').', hasta las '.$ultimoSegundo->format('H:i:s');
    }

    /**
     * «El plazo para reclamar abre el 10/12/2026 a las 08:00 y cierra el 10/12/2026 a las
     * 11:59:59 (hora de Lima)»: la variante de `textoPlazoPorAbrir()` de
     * resources/js/lib/plazo-de-reclamos.ts, con el mismo cálculo, para que el correo y la pantalla
     * del postulante digan lo mismo. El inicio va con horas y minutos, como `formatearFechaHora()`;
     * al fin guardado se le resta un segundo (`Date.parse(fin) - 1000`) y lleva segundos. Todo en
     * hora de Lima. Lo usa el aviso de resultados publicados (feature 007, R-130).
     */
    public function plazoParaReclamar(CarbonImmutable $inicio, CarbonImmutable $fin): string
    {
        $abre = $inicio->setTimezone(self::ZONA);
        $ultimoSegundo = $fin->setTimezone(self::ZONA)->subSecond();

        return 'El plazo para reclamar abre el '.$abre->format('d/m/Y').' a las '.$abre->format('H:i')
            .' y cierra el '.$ultimoSegundo->format('d/m/Y').' a las '.$ultimoSegundo->format('H:i:s').' (hora de Lima)';
    }

    /**
     * «12/12/2026 23:59» en hora de Lima, como lo lee el asistente virtual (feature 007, R-122).
     * Con `$esFinDePlazo`, el último minuto incluido: la BD guarda el minuto siguiente.
     */
    public function paraLeer(CarbonImmutable $instante, bool $esFinDePlazo = false): string
    {
        $local = $instante->setTimezone(self::ZONA);

        return ($esFinDePlazo ? $local->subMinute() : $local)->format('d/m/Y H:i');
    }

    public function esFinDePlazo(string $campo): bool
    {
        return in_array($campo, Convocatoria::FINES_DE_PLAZO, true);
    }
}
