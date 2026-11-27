<?php

namespace App\Http\Requests\Admin;

use App\Enums\PeriodoContratado;
use App\Enums\TipoMunicipalidad;
use App\Models\Municipalidad;
use App\Rules\ProvinciaDeUbigeo;
use App\Rules\Ruc;
use App\Rules\Ubigeo;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edición de los datos de la municipalidad. No admite `slug`: el identificador corto solo se
 * corrige por su propio endpoint (FR-001, FR-002c).
 */
class ActualizarMunicipalidadRequest extends FormRequest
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
            'razon_social' => ['required', 'string', 'max:200'],
            'ruc' => ['required', 'string', new Ruc, Rule::unique('municipalidades', 'ruc')->ignore($this->route('municipalidad'))],
            'ubigeo' => ['required', 'string', new Ubigeo, new ProvinciaDeUbigeo],
            'tipo' => ['required', Rule::enum(TipoMunicipalidad::class)],
            'plan_id' => ['required', 'integer', 'exists:planes,id'],
            'periodo' => ['required', Rule::enum(PeriodoContratado::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'razon_social' => 'razón social',
            'ruc' => 'RUC',
            'ubigeo' => 'ubigeo',
            'tipo' => 'tipo de municipalidad',
            'plan_id' => 'plan',
            'periodo' => 'periodo contratado',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ruc.unique' => 'Ya existe una municipalidad con ese RUC.',
            'plan_id.exists' => 'El plan elegido no existe.',
            'periodo.enum' => 'El periodo debe ser mensual, trimestral o anual.',
        ];
    }
}
