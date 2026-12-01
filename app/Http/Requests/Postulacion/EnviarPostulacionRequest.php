<?php

namespace App\Http\Requests\Postulacion;

use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Envío de la postulación (FR-002 a FR-007, R-84): la `revision` del borrador que el postulante
 * revisó. El formulario no manda ninguna hora: decide la de la BD. US3 agrega las aceptaciones.
 */
class EnviarPostulacionRequest extends FormRequest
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
        return [
            'revision' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['revision' => 'revisión'];
    }
}
