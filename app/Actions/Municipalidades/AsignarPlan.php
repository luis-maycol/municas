<?php

namespace App\Actions\Municipalidades;

use App\Enums\PeriodoContratado;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Services\Auditor;

/**
 * Único escritor de `plan_id`, `periodo` y `precio_pactado_centimos` (FR-009, R-23): copia el
 * precio vigente del plan para el periodo y audita `municipalidad.plan_cambiado` con el origen
 * y los valores antes y después. En el alta recibe la municipalidad aún sin guardar: los tres
 * campos son NOT NULL sin valor por defecto, así que se fijan antes del primer `save()` y la
 * auditoría va después, cuando ya tiene `id`.
 */
class AsignarPlan
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @param  'alta'|'edicion'|'solicitud'  $origen
     */
    public function ejecutar(Municipalidad $municipalidad, Plan $plan, PeriodoContratado $periodo, string $origen): void
    {
        $antes = $municipalidad->exists ? $this->valoresDelPlan($municipalidad) : null;

        $municipalidad->forceFill([
            'plan_id' => $plan->id,
            'periodo' => $periodo,
            'precio_pactado_centimos' => (int) $plan->getAttribute($periodo->columnaDePrecio()),
        ])->save();

        $this->auditor->registrar('municipalidad.plan_cambiado', $municipalidad, [
            'origen' => $origen,
            'antes' => $antes,
            'despues' => $this->valoresDelPlan($municipalidad),
        ]);
    }

    /**
     * @return array{plan_id: int, periodo: string, precio_pactado_centimos: int}
     */
    private function valoresDelPlan(Municipalidad $municipalidad): array
    {
        $periodo = $municipalidad->getAttribute('periodo');

        return [
            'plan_id' => $municipalidad->plan_id,
            'periodo' => $periodo instanceof PeriodoContratado ? $periodo->value : (string) $periodo,
            'precio_pactado_centimos' => (int) $municipalidad->getAttribute('precio_pactado_centimos'),
        ];
    }
}
