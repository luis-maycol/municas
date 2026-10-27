<?php

namespace App\Http\Requests\Admin;

use App\Enums\EstadoSolicitud;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Resolución de una solicitud de corrección de identidad o de eliminación de cuenta por el
 * Súper Admin: aprobar, o rechazar con una observación para el postulante (FR-010a, FR-019).
 */
class ResolverSolicitudRequest extends FormRequest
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
            'estado' => ['required', Rule::in([EstadoSolicitud::Aprobada->value, EstadoSolicitud::Rechazada->value])],
            'observacion' => ['nullable', 'required_if:estado,rechazada', 'string', 'max:2000'],
        ];
    }

    public function estado(): EstadoSolicitud
    {
        return EstadoSolicitud::from($this->string('estado')->value());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estado.required' => 'Falta indicar si la solicitud se aprueba o se rechaza.',
            'estado.in' => 'La solicitud solo puede aprobarse o rechazarse.',
            'observacion.required_if' => 'Para rechazar, falta la observación que recibirá el postulante.',
            'observacion.max' => 'La observación no puede superar los 2000 caracteres.',
        ];
    }
}
