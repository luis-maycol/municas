<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\TipoEtapaEvaluacion;
use App\Http\Requests\Rrhh\Concerns\ConFeDeErratas;
use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Configuración de la evaluación (FR-011, FR-012): peso, puntaje máximo y mínimo aprobatorio de
 * la evaluación curricular y de la entrevista, y las bonificaciones de ley. Los puntajes van con
 * a lo sumo dos decimales; se comparan en centésimas, sin `float`.
 *
 * @phpstan-type EtapaDelFormulario array{peso_porcentaje: int, puntaje_maximo: string, puntaje_minimo: string}
 */
class GuardarEvaluacionRequest extends FormRequest
{
    use ConFeDeErratas;

    private const string PUNTAJE = '/^\d{1,3}(\.\d{1,2})?$/';

    public function authorize(): bool
    {
        $convocatoria = $this->route('convocatoria');

        return $convocatoria instanceof Convocatoria && ($this->user()?->can('update', $convocatoria) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reglas = [
            'etapas' => ['required', 'array:'.implode(',', array_column(TipoEtapaEvaluacion::cases(), 'value'))],
            'bonificacion_discapacidad' => ['sometimes', 'boolean'],
            'bonificacion_ffaa' => ['sometimes', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
            ...$this->reglasDeFeDeErratas(),
        ];

        foreach (TipoEtapaEvaluacion::cases() as $tipo) {
            $reglas["etapas.{$tipo->value}"] = ['required', 'array'];
            $reglas["etapas.{$tipo->value}.peso_porcentaje"] = ['required', 'integer', 'between:0,100'];
            $reglas["etapas.{$tipo->value}.puntaje_maximo"] = ['required', 'string', 'regex:'.self::PUNTAJE];
            $reglas["etapas.{$tipo->value}.puntaje_minimo"] = ['required', 'string', 'regex:'.self::PUNTAJE];
        }

        return $reglas;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $mensajes = [];

        foreach (TipoEtapaEvaluacion::cases() as $tipo) {
            foreach (['puntaje_maximo', 'puntaje_minimo'] as $campo) {
                $mensajes["etapas.{$tipo->value}.{$campo}.regex"] = 'El puntaje va con a lo sumo dos decimales, entre 0 y 999.99.';
                $mensajes["etapas.{$tipo->value}.{$campo}.string"] = 'El puntaje va con a lo sumo dos decimales, entre 0 y 999.99.';
            }

            $mensajes["etapas.{$tipo->value}.peso_porcentaje.between"] = 'El peso es un porcentaje entero de 0 a 100.';
        }

        return $mensajes;
    }

    /**
     * Máximo mayor que 0, mínimo no mayor que el máximo y pesos que suman 100 (FR-011).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                if ($validador->errors()->isNotEmpty()) {
                    return;
                }

                $suma = 0;

                foreach ($this->etapas() as $tipo => $etapa) {
                    $maximo = self::centesimas($etapa['puntaje_maximo']);

                    if ($maximo === 0) {
                        $validador->errors()->add("etapas.{$tipo}.puntaje_maximo", 'El puntaje máximo debe ser mayor que 0.');
                    } elseif (self::centesimas($etapa['puntaje_minimo']) > $maximo) {
                        $validador->errors()->add("etapas.{$tipo}.puntaje_minimo", 'El puntaje mínimo aprobatorio no puede ser mayor que el puntaje máximo.');
                    }

                    $suma += $etapa['peso_porcentaje'];
                }

                if ($suma !== 100) {
                    $validador->errors()->add('etapas', 'Los pesos de la evaluación curricular y de la entrevista personal deben sumar 100 %.');
                }
            },
        ];
    }

    /**
     * @return array<string, EtapaDelFormulario>
     */
    public function etapas(): array
    {
        $etapas = [];

        foreach (TipoEtapaEvaluacion::cases() as $tipo) {
            $etapas[$tipo->value] = [
                'peso_porcentaje' => $this->integer("etapas.{$tipo->value}.peso_porcentaje"),
                'puntaje_maximo' => $this->string("etapas.{$tipo->value}.puntaje_maximo")->toString(),
                'puntaje_minimo' => $this->string("etapas.{$tipo->value}.puntaje_minimo")->toString(),
            ];
        }

        return $etapas;
    }

    /**
     * Bonificaciones que llegaron en la petición; las ausentes no cambian.
     *
     * @return array{bonificacion_discapacidad?: bool, bonificacion_ffaa?: bool}
     */
    public function bonificaciones(): array
    {
        $bonificaciones = [];

        foreach (['bonificacion_discapacidad', 'bonificacion_ffaa'] as $campo) {
            if ($this->has($campo)) {
                $bonificaciones[$campo] = $this->boolean($campo);
            }
        }

        return $bonificaciones;
    }

    public function version(): int
    {
        return $this->integer('version');
    }

    /**
     * «70.5» ⇒ 7050, sin `float`.
     */
    private static function centesimas(string $puntaje): int
    {
        [$entero, $decimales] = array_pad(explode('.', $puntaje), 2, '');

        return (int) $entero * 100 + (int) str_pad($decimales, 2, '0');
    }
}
