<?php

namespace App\Http\Requests\Admin;

use App\Models\SolicitudDemo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Decisión del Súper Admin sobre una solicitud de demo pendiente: atenderla con una nota
 * opcional o descartarla como spam, lo que la anonimiza (FR-020, FR-020a).
 */
class AtenderDemoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $solicitud = $this->route('solicitud');

        return $solicitud instanceof SolicitudDemo
            && ($this->user()?->can($this->esDescarte() ? 'descartar' : 'atender', $solicitud) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['atender', 'descartar'])],
            'nota' => ['nullable', 'string', 'max:1000', 'prohibited_unless:decision,atender'],
        ];
    }

    public function esDescarte(): bool
    {
        return $this->input('decision') === 'descartar';
    }

    public function nota(): ?string
    {
        $nota = $this->input('nota');

        return is_string($nota) && $nota !== '' ? $nota : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.required' => 'Falta indicar si la solicitud se atiende o se descarta.',
            'decision.in' => 'La solicitud solo puede atenderse o descartarse.',
            'nota.max' => 'La nota no puede superar los 1000 caracteres.',
            'nota.prohibited_unless' => 'La nota solo se registra al atender la solicitud.',
        ];
    }
}
