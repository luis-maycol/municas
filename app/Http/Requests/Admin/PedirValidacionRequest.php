<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Consulta que el Súper Admin envía al correo del postulante para validar su solicitud de
 * corrección antes de resolverla (FR-010a).
 */
class PedirValidacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->esSuperAdmin() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'consulta' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consulta.required' => 'Escribe la consulta que recibirá el postulante.',
            'consulta.max' => 'La consulta no puede superar los 2000 caracteres.',
        ];
    }
}
