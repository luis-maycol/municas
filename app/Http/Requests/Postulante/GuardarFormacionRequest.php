<?php

namespace App\Http\Requests\Postulante;

use App\Enums\NivelFormacion;
use App\Models\Postulante;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Formación del postulante: nivel, institución, carrera o grado y fecha de obtención son
 * obligatorios (FR-013). El tope de 20 lo comprueba el controlador con la fila bloqueada.
 */
class GuardarFormacionRequest extends FormRequest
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
            'nivel' => ['required', Rule::enum(NivelFormacion::class)],
            'institucion' => ['required', 'string', 'max:200'],
            'carrera' => ['required', 'string', 'max:200'],
            'fecha_obtencion' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nivel.required' => 'Elige el nivel de la formación.',
            'nivel.enum' => 'El nivel de la formación no es válido.',
            'institucion.required' => 'Escribe la institución.',
            'institucion.max' => 'La institución no puede superar los 200 caracteres.',
            'carrera.required' => 'Escribe la carrera o el grado.',
            'carrera.max' => 'La carrera o el grado no puede superar los 200 caracteres.',
            'fecha_obtencion.required' => 'Indica la fecha de obtención.',
            'fecha_obtencion.date_format' => 'La fecha de obtención no es válida.',
        ];
    }
}
