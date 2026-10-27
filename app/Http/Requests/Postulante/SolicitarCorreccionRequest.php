<?php

namespace App\Http\Requests\Postulante;

use App\Models\Postulante;
use App\Rules\Dni;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Solicitud de corrección de identidad: el dato, el valor correcto y el motivo son
 * obligatorios, sin adjuntos en esta feature (FR-010a). El valor se valida con el formato
 * del dato que corrige.
 */
class SolicitarCorreccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $postulante = $this->user()?->postulante;

        return $postulante instanceof Postulante && $this->user()->can('update', $postulante);
    }

    protected function prepareForValidation(): void
    {
        $valor = $this->input('valor_solicitado');

        if (is_string($valor)) {
            $this->merge(['valor_solicitado' => Str::squish($valor)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $formato = match ($this->input('campo')) {
            'dni' => [new Dni],
            'fecha_nacimiento' => ['date_format:Y-m-d'],
            default => ['max:150'],
        };

        return [
            'campo' => ['required', 'string', Rule::in(['dni', 'nombres', 'fecha_nacimiento'])],
            'valor_solicitado' => ['required', 'string', ...$formato],
            'motivo' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'campo.required' => 'Elige el dato que quieres corregir.',
            'campo.in' => 'Solo puedes pedir corregir tu DNI, tus nombres o tu fecha de nacimiento.',
            'valor_solicitado.required' => 'Escribe el dato correcto.',
            'valor_solicitado.max' => 'El dato correcto no puede superar los 150 caracteres.',
            'valor_solicitado.date_format' => 'La fecha correcta no es válida.',
            'motivo.required' => 'Cuéntanos por qué hay que corregir el dato.',
            'motivo.max' => 'El motivo no puede superar los 2000 caracteres.',
        ];
    }
}
