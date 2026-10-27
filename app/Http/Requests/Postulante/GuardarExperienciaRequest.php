<?php

namespace App\Http\Requests\Postulante;

use App\Models\Postulante;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Experiencia del postulante: entidad, cargo y fecha de inicio obligatorios, y fecha de fin
 * o la marca «actual» (FR-013). Con «actual» la fecha de fin se descarta, como exige el
 * CHECK de la tabla. El tope de 30 lo comprueba el controlador con la fila bloqueada.
 */
class GuardarExperienciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $postulante = $this->user()?->postulante;

        return $postulante instanceof Postulante && $this->user()->can('update', $postulante);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'actual' => $this->boolean('actual'),
            'es_sector_publico' => $this->boolean('es_sector_publico'),
        ]);

        if ($this->boolean('actual')) {
            $this->merge(['fecha_fin' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'entidad' => ['required', 'string', 'max:200'],
            'cargo' => ['required', 'string', 'max:200'],
            'funciones' => ['nullable', 'string', 'max:5000'],
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['nullable', 'required_unless:actual,true', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio'],
            'actual' => ['boolean'],
            'es_sector_publico' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'entidad.required' => 'Escribe la entidad o empresa.',
            'entidad.max' => 'La entidad no puede superar los 200 caracteres.',
            'cargo.required' => 'Escribe el cargo.',
            'cargo.max' => 'El cargo no puede superar los 200 caracteres.',
            'funciones.max' => 'Las funciones no pueden superar los 5000 caracteres.',
            'fecha_inicio.required' => 'Indica la fecha de inicio.',
            'fecha_inicio.date_format' => 'La fecha de inicio no es válida.',
            'fecha_fin.required_unless' => 'Indica la fecha de fin o marca que es tu trabajo actual.',
            'fecha_fin.date_format' => 'La fecha de fin no es válida.',
            'fecha_fin.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
        ];
    }
}
