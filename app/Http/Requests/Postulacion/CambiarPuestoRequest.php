<?php

namespace App\Http\Requests\Postulacion;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Cambio de puesto del borrador (FR-008a): el puesto debe ser de la convocatoria de la ruta, como
 * al iniciar, y `revision` es la que vio el postulante (R-85).
 */
class CambiarPuestoRequest extends IniciarPostulacionRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'revision' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'revision' => 'revisión'];
    }
}
