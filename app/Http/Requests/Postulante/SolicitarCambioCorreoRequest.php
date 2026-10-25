<?php

namespace App\Http\Requests\Postulante;

use App\Models\Postulante;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * El correo nuevo no puede ser de otra cuenta ni estar en un cambio vigente de otra persona
 * (data-model.md §cambios_correo, FR-010b). Los pendientes propios se anulan al pedir otro.
 */
class SolicitarCambioCorreoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $postulante = $this->user()?->postulante;

        return $postulante instanceof Postulante && $this->user()->can('update', $postulante);
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => Str::lower((string) preg_replace('/\s+/u', '', $email))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                Rule::unique('cambios_correo', 'email_nuevo')->where(
                    fn ($consulta) => $consulta
                        ->whereNull('confirmado_en')
                        ->where('vence_en', '>', app(RelojDeBaseDeDatos::class)->expresionAhora())
                        ->where('user_id', '!=', $this->user()?->id),
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Ingresa el correo nuevo.',
            'email.email' => 'El correo electrónico no es válido.',
            'email.unique' => 'Ese correo ya lo usa otra cuenta.',
        ];
    }
}
