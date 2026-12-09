<?php

namespace App\Http\Requests\Evaluacion;

use App\Models\Convocatoria;
use App\Models\Evaluacion;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Orden elegido por el comité para un grupo de postulaciones empatadas (FR-017). Que de verdad
 * estén empatadas, el comité vigente y la ventana los vuelve a comprobar la acción dentro del
 * candado.
 */
class FijarDesempateRequest extends FormRequest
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
        return [
            'puesto_id' => ['required', 'integer'],
            'orden' => ['required', 'array', 'min:2'],
            'orden.*' => ['required', 'integer', 'distinct'],
            'justificacion' => ['required', 'string', 'max:1000'],
            'reclamo_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'orden.min' => 'Debe definirse el orden de al menos dos postulaciones.',
            'justificacion.required' => 'La justificación del desempate es obligatoria.',
            'justificacion.max' => 'La justificación no puede pasar de 1 000 caracteres.',
        ];
    }

    public function puestoId(): int
    {
        return (int) $this->validated('puesto_id');
    }

    /**
     * @return list<int>
     */
    public function orden(): array
    {
        return array_map('intval', array_values((array) $this->validated('orden')));
    }

    public function justificacion(): string
    {
        return trim((string) $this->validated('justificacion'));
    }

    public function reclamoId(): ?int
    {
        $reclamo = $this->validated('reclamo_id');

        return $reclamo === null ? null : (int) $reclamo;
    }
}
