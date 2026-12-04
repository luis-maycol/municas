<?php

namespace App\Http\Requests\Postulacion;

use App\Enums\TipoBonificacion;
use App\Models\Convocatoria;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Bonificaciones de ley marcadas en el paso «Expediente» (FR-018). Que estén activas en la
 * convocatoria lo comprueba `GuardarBorrador::bonificaciones()`. `revision` es la que vio el
 * postulante (R-85).
 */
class GuardarBonificacionesRequest extends FormRequest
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
            'bonificaciones' => ['nullable', 'array', 'max:'.count(TipoBonificacion::cases())],
            'bonificaciones.*' => ['distinct', Rule::enum(TipoBonificacion::class)],
            'revision' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['bonificaciones.*' => 'bonificación', 'revision' => 'revisión'];
    }

    /**
     * @return list<TipoBonificacion>
     */
    public function bonificaciones(): array
    {
        return array_values(array_map(
            fn (string $tipo): TipoBonificacion => TipoBonificacion::from($tipo),
            (array) $this->validated('bonificaciones', []),
        ));
    }
}
