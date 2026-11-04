<?php

namespace App\Http\Requests\Admin;

use App\Models\SolicitudCambioPlan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Decisión del Súper Admin sobre una solicitud de cambio de plan pendiente (FR-027, FR-028,
 * R-25): aprobar con el precio que vio en pantalla (`precio_esperado_centimos`) o rechazar con
 * una observación obligatoria de 1 a 1 000 caracteres, que no se admite al aprobar.
 */
class ResolverCambioPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $solicitud = $this->route('solicitud');

        return $solicitud instanceof SolicitudCambioPlan
            && ($this->user()?->can('resolver', $solicitud) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['aprobar', 'rechazar'])],
            'observacion' => ['required_if:decision,rechazar', 'prohibited_if:decision,aprobar', 'nullable', 'string', 'max:1000'],
            'precio_esperado_centimos' => ['required_if:decision,aprobar', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function aprueba(): bool
    {
        return $this->input('decision') === 'aprobar';
    }

    public function observacion(): ?string
    {
        $observacion = $this->input('observacion');

        return is_string($observacion) && $observacion !== '' ? $observacion : null;
    }

    public function precioEsperado(): ?int
    {
        return $this->filled('precio_esperado_centimos') ? $this->integer('precio_esperado_centimos') : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => 'Falta indicar si la solicitud se aprueba o se rechaza.',
            'decision.in' => 'La solicitud solo puede aprobarse o rechazarse.',
            'observacion.required_if' => 'Para rechazar la solicitud hace falta una observación.',
            'observacion.prohibited_if' => 'La observación solo se registra al rechazar la solicitud.',
            'observacion.max' => 'La observación no puede superar los 1000 caracteres.',
            'precio_esperado_centimos.required_if' => 'Falta el precio que se aplicará; es necesario recargar la página.',
            'precio_esperado_centimos.integer' => 'El precio que se aplicará no es válido.',
            'precio_esperado_centimos.min' => 'El precio que se aplicará no es válido.',
        ];
    }
}
