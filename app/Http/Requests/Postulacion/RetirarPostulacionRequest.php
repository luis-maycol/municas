<?php

namespace App\Http\Requests\Postulacion;

use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Retiro de la postulación (FR-010): exige la confirmación del diálogo.
 */
class RetirarPostulacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('convocatoria') instanceof Convocatoria;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['confirmacion' => ['required', 'accepted']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirmacion.accepted' => 'Confirma que quieres retirar tu postulación.', 'confirmacion.required' => 'Confirma que quieres retirar tu postulación.'];
    }
}
