<?php

namespace App\Http\Requests\Rrhh;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Orden nuevo de los puestos: sus `ids` en el orden en que se muestran (FR-003).
 */
class OrdenarPuestosRequest extends CambioDeConvocatoriaRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_map(intval(...), array_values((array) $this->validated('ids')));
    }
}
