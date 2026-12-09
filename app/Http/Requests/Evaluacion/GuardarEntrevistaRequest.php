<?php

namespace App\Http\Requests\Evaluacion;

use App\Enums\CriterioEntrevista;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Services\CalculadoraDeResultados;
use App\Services\PuntajesDeEntrevista;
use App\Services\ResultadosDeEtapa;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Puntajes de la entrevista de una postulación apta (FR-011, FR-012). Los criterios llegan como
 * texto con a lo sumo dos decimales y se convierten a centésimas; «No se presentó» no lleva
 * puntajes. La vigencia del comité, la ventana y la versión las vuelve a comprobar la acción
 * dentro del candado.
 */
class GuardarEntrevistaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $convocatoria = $this->route('convocatoria');

        return $convocatoria instanceof Convocatoria
            && Gate::allows('evaluar', [Evaluacion::class, $convocatoria]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reglas = [
            'version' => ['required', 'integer', 'min:1'],
            'no_se_presento' => ['nullable', 'boolean'],
            'criterios' => ['exclude_if:no_se_presento,true,1', 'required', 'array'],
            'reclamo_id' => ['nullable', 'integer'],
        ];

        foreach (CriterioEntrevista::cases() as $criterio) {
            $reglas["criterios.{$criterio->value}"] = ['exclude_if:no_se_presento,true,1', 'required'];
        }

        return $reglas;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'version.required' => 'Recarga la página: falta la versión de la evaluación.',
            'criterios.required' => 'El puntaje de los cuatro criterios es obligatorio, o se marca «No se presentó».',
            'criterios.*.required' => 'El puntaje de este criterio es obligatorio.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validador): void {
            if ($validador->errors()->isNotEmpty() || $this->noSePresento()) {
                return;
            }

            $convocatoria = $this->route('convocatoria');
            $maximos = $convocatoria instanceof Convocatoria
                ? app(CalculadoraDeResultados::class)->maximosDeCriterio(app(ResultadosDeEtapa::class)->limitesDeEntrevista($convocatoria)['maximo'])
                : [];

            foreach (CriterioEntrevista::cases() as $criterio) {
                $valor = PuntajesDeEntrevista::convertir($this->input("criterios.{$criterio->value}"));
                $campo = "criterios.{$criterio->value}";

                if ($valor === null) {
                    $validador->errors()->add($campo, 'El puntaje no puede ser negativo y admite a lo sumo dos decimales.');
                } elseif ($valor > ($maximos[$criterio->value] ?? 0)) {
                    $validador->errors()->add($campo, 'No puede pasar de '.PuntajesDeEntrevista::formatear($maximos[$criterio->value] ?? 0).' puntos.');
                }
            }
        }];
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function noSePresento(): bool
    {
        return $this->boolean('no_se_presento');
    }

    /**
     * `null` si no se presentó.
     */
    public function puntajes(): ?PuntajesDeEntrevista
    {
        if ($this->noSePresento()) {
            return null;
        }

        $centesimas = [];

        foreach (CriterioEntrevista::cases() as $criterio) {
            $centesimas[$criterio->value] = (int) PuntajesDeEntrevista::convertir($this->input("criterios.{$criterio->value}"));
        }

        return new PuntajesDeEntrevista($centesimas);
    }

    public function reclamoId(): ?int
    {
        $reclamo = $this->validated('reclamo_id');

        return $reclamo === null ? null : (int) $reclamo;
    }
}
