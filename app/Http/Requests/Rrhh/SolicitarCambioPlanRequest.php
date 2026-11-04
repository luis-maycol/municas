<?php

namespace App\Http\Requests\Rrhh;

use App\Enums\PeriodoContratado;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * RRHH pide otro plan visible y periodo con un comentario (FR-024, R-25). La combinación debe
 * ser distinta de la contratada, leída del Primary porque decide estado (Regla 6). La única
 * pendiente por municipalidad la garantiza el `UNIQUE` en `SolicitarCambioPlan`.
 */
class SolicitarCambioPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $municipalidad = $this->route('municipalidad');

        return $municipalidad instanceof Municipalidad
            && ($this->user()?->can('create', [SolicitudCambioPlan::class, $municipalidad]) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists('planes', 'id')->where('visible', true)],
            'periodo' => ['required', Rule::enum(PeriodoContratado::class)],
            'comentario' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validador): void {
                if ($validador->errors()->hasAny(['plan_id', 'periodo'])) {
                    return;
                }

                /** @var Municipalidad $municipalidad */
                $municipalidad = $this->route('municipalidad');
                $actual = Municipalidad::query()->useWritePdo()->findOrFail($municipalidad->id);

                if ($actual->plan_id === $this->integer('plan_id') && $actual->periodo === $this->periodo()) {
                    $validador->errors()->add('plan_id', 'Ese plan con ese periodo ya es el contratado: el cambio debe ser a otro plan o a otro periodo.');
                }
            },
        ];
    }

    public function plan(): Plan
    {
        return Plan::query()->useWritePdo()->findOrFail($this->integer('plan_id'));
    }

    public function periodo(): PeriodoContratado
    {
        return PeriodoContratado::from($this->string('periodo')->toString());
    }

    public function comentario(): string
    {
        return $this->string('comentario')->toString();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'plan_id' => 'plan',
            'periodo' => 'periodo',
            'comentario' => 'comentario',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plan_id.required' => 'Falta elegir el plan.',
            'plan_id.integer' => 'El plan elegido no está disponible.',
            'plan_id.exists' => 'El plan elegido no está disponible.',
            'periodo.required' => 'Falta elegir el periodo.',
            'periodo.enum' => 'El periodo debe ser mensual, trimestral o anual.',
            'comentario.required' => 'Falta el comentario con el motivo del cambio.',
            'comentario.max' => 'El comentario no puede superar los 1000 caracteres.',
        ];
    }
}
