<?php

namespace App\Http\Requests\Evaluacion;

use App\Enums\EtapaDeResultados;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Pedido de publicar los resultados de una etapa (FR-024): solo RRHH. `acta_id` es el acta firmada
 * que se publica; si falta o no es la vigente, la acción responde 422 en `acta`. El plazo de
 * reclamos de la curricular es el del cronograma, así que no se envía.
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
            'etapa' => ['required', 'in:'.EtapaDeResultados::Curricular->value],
            'acta_id' => ['nullable', 'integer'],
        ];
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
