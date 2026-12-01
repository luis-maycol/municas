<?php

namespace App\Http\Requests\Postulacion;

use App\Enums\TipoAceptacion;
use App\Models\Convocatoria;
use App\Services\AceptacionDeclarada;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Envío de la postulación (FR-002 a FR-007, FR-019 a FR-021, R-84, R-89): la `revision` del
 * borrador que el postulante revisó, lo que aceptó con la huella que se le mostró y el
 * consentimiento. El formulario no manda ninguna hora: decide la de la BD. Sin `consentimiento`,
 * el tratamiento de datos cuenta como no aceptado aunque venga en la lista.
 */
class EnviarPostulacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('convocatoria') instanceof Convocatoria;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:0'],
            'aceptaciones' => ['nullable', 'array', 'max:'.MarcarDeclaracionesRequest::MAXIMO_DE_DECLARACIONES],
            ...MarcarDeclaracionesRequest::reglasDeAceptacion('aceptaciones'),
            'consentimiento' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['revision' => 'revisión'];
    }

    /**
     * @return list<AceptacionDeclarada>
     */
    public function aceptaciones(): array
    {
        $aceptadas = MarcarDeclaracionesRequest::aceptacionesDe($this, 'aceptaciones');

        if ($this->boolean('consentimiento')) {
            return $aceptadas;
        }

        return array_values(array_filter($aceptadas, fn (AceptacionDeclarada $aceptada): bool => $aceptada->tipo !== TipoAceptacion::ConsentimientoDatos));
    }
}
