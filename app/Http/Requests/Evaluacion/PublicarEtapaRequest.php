<?php

namespace App\Http\Requests\Evaluacion;

use App\Enums\EtapaDeResultados;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Services\CronogramaDeLima;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Pedido de publicar los resultados de una etapa (FR-024): solo RRHH. `acta_id` es el acta firmada
 * que se publica; si falta o no es la vigente, la acción responde 422 en `acta`. El plazo de
 * reclamos de la curricular es el del cronograma, así que no se envía; el de los finales lo ingresa
 * RRHH en hora de Lima (`Y-m-d\TH:i`, con el fin como último minuto incluido).
 */
class PublicarEtapaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $convocatoria = $this->route('convocatoria');

        return $convocatoria instanceof Convocatoria
            && Gate::allows('gestionar', [Evaluacion::class, $convocatoria]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'etapa' => ['required', 'in:'.EtapaDeResultados::Curricular->value.','.EtapaDeResultados::Finales->value],
            'acta_id' => ['nullable', 'integer'],
            'reclamos_inicio' => ['nullable', 'string'],
            'reclamos_fin' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validador): void {
            foreach (['reclamos_inicio', 'reclamos_fin'] as $campo) {
                if ($this->filled($campo) && $this->instante($campo) === null) {
                    $validador->errors()->add($campo, 'La fecha y la hora deben ser válidas.');
                }
            }
        }];
    }

    /**
     * Inicio del plazo ingresado, en UTC; `null` si no se envió.
     */
    public function reclamosInicio(): ?CarbonImmutable
    {
        return $this->instante('reclamos_inicio');
    }

    /**
     * Fin del plazo ingresado, en UTC y como el minuto siguiente al último incluido.
     */
    public function reclamosFin(): ?CarbonImmutable
    {
        return $this->instante('reclamos_fin');
    }

    private function instante(string $campo): ?CarbonImmutable
    {
        return $this->filled($campo)
            ? app(CronogramaDeLima::class)->aUtc($campo === 'reclamos_fin' ? 'reclamos_fin_en' : 'reclamos_inicio_en', $this->string($campo)->toString())
            : null;
    }

    public function etapa(): EtapaDeResultados
    {
        return EtapaDeResultados::from($this->string('etapa')->toString());
    }

    public function actaId(): ?int
    {
        return $this->filled('acta_id') ? $this->integer('acta_id') : null;
    }
}
