<?php

namespace App\Http\Requests\Evaluacion;

use App\Enums\EtapaDeResultados;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Pedido de generar el acta de una etapa (FR-020): solo RRHH de la municipalidad. Por ahora solo
 * la etapa curricular; las demás llegan con sus historias.
 */
class GenerarActaRequest extends FormRequest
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
        ];
    }

    public function etapa(): EtapaDeResultados
    {
        return EtapaDeResultados::from($this->string('etapa')->toString());
    }
}
