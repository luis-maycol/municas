<?php

namespace App\Http\Requests\Postulante;

use App\Models\Postulante;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Desde el perfil solo cambia el celular: DNI, nombres y fecha de nacimiento se corrigen por
 * solicitud y el correo con su propio flujo de confirmación (FR-010a).
 */
class ActualizarPerfilRequest extends FormRequest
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
            'celular' => ['required', 'string', 'regex:/^9\d{8}$/D'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'celular.required' => 'Ingresa tu número de celular.',
            'celular.regex' => 'El celular debe tener 9 dígitos y empezar con 9.',
        ];
    }
}
