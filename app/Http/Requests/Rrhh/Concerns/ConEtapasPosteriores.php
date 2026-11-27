<?php

namespace App\Http\Requests\Rrhh\Concerns;

use App\Http\Requests\Rrhh\GuardarCronogramaRequest;
use App\Models\Convocatoria;
use App\Services\CronogramaDeLima;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/**
 * Fechas desde la evaluación curricular (`Convocatoria::POSTERIORES_AL_CIERRE`) en hora de Lima,
 * para la prórroga y el cambio de etapas posteriores (FR-006a, FR-023, R-63, R-73). Una fecha
 * que no llega conserva la guardada; el orden se comprueba con el cierre y las fechas que
 * quedarían, con un error en la etapa que lo rompe. Los `CHECK` son la red de seguridad.
 */
trait ConEtapasPosteriores
{
    /**
     * @return array<string, list<string>>
     */
    protected function reglasDeEtapasPosteriores(): array
    {
        $reglas = [];

        foreach (Convocatoria::POSTERIORES_AL_CIERRE as $campo) {
            $reglas[$campo] = ['nullable', 'string', 'date_format:'.CronogramaDeLima::FORMATO];
        }

        return $reglas;
    }

    /**
     * @return array<string, string>
     */
    protected function mensajesDeEtapasPosteriores(): array
    {
        $mensajes = [];

        foreach (Convocatoria::POSTERIORES_AL_CIERRE as $campo) {
            $mensajes["{$campo}.date_format"] = GuardarCronogramaRequest::FORMATO_INVALIDO;
            $mensajes["{$campo}.string"] = GuardarCronogramaRequest::FORMATO_INVALIDO;
        }

        return $mensajes;
    }

    /**
     * Solo las etapas posteriores que llegaron, en UTC (los fines, como el minuto siguiente).
     *
     * @return array<string, CarbonImmutable>
     */
    public function posteriores(): array
    {
        $cronograma = app(CronogramaDeLima::class);
        $fechas = [];

        foreach (Convocatoria::POSTERIORES_AL_CIERRE as $campo) {
            $valor = $this->input($campo);
            $instante = is_string($valor) && $valor !== '' ? $cronograma->aUtc($campo, $valor) : null;

            if ($instante !== null) {
                $fechas[$campo] = $instante;
            }
        }

        return $fechas;
    }

    /**
     * Comprueba el orden desde el cierre con las fechas que quedarían: las enviadas sobre las
     * guardadas.
     */
    protected function validarOrdenDesdeElCierre(Validator $validador, ?CarbonImmutable $cierre): void
    {
        $convocatoria = $this->route('convocatoria');

        if (! $convocatoria instanceof Convocatoria) {
            return;
        }

        $fechas = ['postulacion_cierre_en' => $cierre];

        foreach (Convocatoria::POSTERIORES_AL_CIERRE as $campo) {
            $guardada = $convocatoria->getAttribute($campo);
            $fechas[$campo] = $guardada instanceof CarbonImmutable ? $guardada : null;
        }

        GuardarCronogramaRequest::validarOrden($validador, [...$fechas, ...$this->posteriores()]);
    }
}
