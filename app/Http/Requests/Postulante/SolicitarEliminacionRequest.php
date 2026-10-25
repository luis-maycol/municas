<?php

namespace App\Http\Requests\Postulante;

use App\Models\Postulante;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Solicitud de eliminación de la cuenta; el motivo es opcional (FR-019).
 */
class SolicitarEliminacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $postulante = $this->user()?->postulante;

        return $postulante instanceof Postulante && $this->user()->can('update', $postulante);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.max' => 'El motivo no puede superar los 2000 caracteres.',
        ];
    }
}
