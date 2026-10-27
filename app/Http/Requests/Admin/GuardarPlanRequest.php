<?php

namespace App\Http\Requests\Admin;

use App\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de planes (FR-005). Los límites son enteros ≥ 1 y caben en un `unsigned int`.
 */
class GuardarPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('plan');
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $plan instanceof Plan ? $user->can('update', $plan) : $user->can('create', Plan::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $limite = ['required', 'integer', 'min:1', 'max:4294967295'];

        return [
            'nombre' => ['required', 'string', 'max:60', Rule::unique('planes', 'nombre')->ignore($this->route('plan'))],
            'max_convocatorias_activas' => $limite,
            'max_usuarios' => $limite,
            'max_almacenamiento_mb' => $limite,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre del plan',
            'max_convocatorias_activas' => 'máximo de convocatorias activas',
            'max_usuarios' => 'máximo de usuarios',
            'max_almacenamiento_mb' => 'máximo de almacenamiento (MB)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.unique' => 'Ya existe un plan con ese nombre.',
        ];
    }
}
