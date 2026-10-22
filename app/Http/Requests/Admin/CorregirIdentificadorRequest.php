<?php

namespace App\Http\Requests\Admin;

use App\Models\Municipalidad;
use App\Rules\SlugMunicipalidad;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Corrección del identificador corto. Se autoriza con `update`: que haya convocatorias
 * publicadas lo decide `CorregirIdentificadorCorto`, que responde 422 con el motivo (FR-002c).
 */
class CorregirIdentificadorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $municipalidad = $this->route('municipalidad');

        return $municipalidad instanceof Municipalidad
            && ($this->user()?->can('update', $municipalidad) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', new SlugMunicipalidad, 'unique:municipalidades,slug'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'slug' => 'identificador corto',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.unique' => 'Ese identificador corto ya está en uso; elija otro.',
        ];
    }
}
