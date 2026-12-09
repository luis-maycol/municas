<?php

namespace App\Http\Requests\Reclamos;

use App\Enums\EstadoReclamo;
use App\Models\Evaluacion;
use App\Models\Reclamo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Resolución de un reclamo (FR-031): «fundado» o «infundado» y una respuesta obligatoria de hasta
 * 3 000 caracteres. Solo el comité vigente de la convocatoria del reclamo; que ya esté resuelto lo
 * vuelve a comprobar la acción con un `UPDATE` condicional.
 */
class ResolverReclamoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $reclamo = $this->route('reclamo');

        return $reclamo instanceof Reclamo
            && Gate::allows('resolverReclamo', [Evaluacion::class, $reclamo]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'estado' => ['required', Rule::in([EstadoReclamo::Fundado->value, EstadoReclamo::Infundado->value])],
            'respuesta' => ['required', 'string', 'max:3000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estado.required' => 'Debe indicarse si el reclamo es fundado o infundado.',
            'estado.in' => 'Debe indicarse si el reclamo es fundado o infundado.',
            'respuesta.required' => 'La respuesta al postulante es obligatoria.',
            'respuesta.max' => 'La respuesta no puede pasar de 3 000 caracteres.',
        ];
    }

    public function estado(): EstadoReclamo
    {
        return EstadoReclamo::from((string) $this->validated('estado'));
    }

    public function respuesta(): string
    {
        return trim((string) $this->validated('respuesta'));
    }
}
