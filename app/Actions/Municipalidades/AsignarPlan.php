<?php

namespace App\Actions\Municipalidades;

use App\Enums\EstadoMunicipalidad;
use App\Enums\PeriodoContratado;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;

/**
 * Único escritor de `plan_id`, `periodo` y `precio_pactado_centimos` (FR-009, R-23): copia el
 * precio vigente del plan para el periodo y audita `municipalidad.plan_cambiado` con el origen
 * y los valores antes y después. En el alta recibe la municipalidad aún sin guardar: los tres
 * campos son NOT NULL sin valor por defecto, así que se fijan antes del primer `save()` y la
 * auditoría va después, cuando ya tiene `id`. Guardar y auditar van en una transacción (anidada
 * en la del alta). La aprobación de una solicitud usa `ejecutarSiEstaActiva()`, que escribe con
 * una sentencia condicional sobre el estado de la municipalidad.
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

        DB::transaction(function () use ($municipalidad, $plan, $periodo, $origen, $antes): void {
            $municipalidad->forceFill([
                'plan_id' => $plan->id,
                'periodo' => $periodo,
                'precio_pactado_centimos' => $plan->precio($periodo),
            ])->save();

            $this->auditor->registrar('municipalidad.plan_cambiado', $municipalidad, [
                'origen' => $origen,
                'antes' => $antes,
                'despues' => $this->valoresDelPlan($municipalidad),
            ]);
        });
    }

    /**
     * Aplica el plan de una solicitud aprobada (origen `solicitud`) solo si la municipalidad sigue
     * activa, con la sentencia condicional `WHERE estado = 'activa'` y sin bloquear filas (FR-026,
     * FR-028, R-25). Devuelve `false` sin cambiar ni auditar nada si afectó 0 filas: quien la
     * llama revierte su transacción. Si una alta tiene la fila bloqueada (R-08), espera, y los
     * nuevos límites rigen desde la siguiente operación.
     */
    public function ejecutarSiEstaActiva(Municipalidad $municipalidad, Plan $plan, PeriodoContratado $periodo): bool
    {
        $antes = $this->valoresDelPlan($municipalidad);

        return DB::transaction(function () use ($municipalidad, $plan, $periodo, $antes): bool {
            $filas = Municipalidad::query()
                ->whereKey($municipalidad->id)
                ->where('estado', EstadoMunicipalidad::Activa)
                ->update([
                    'plan_id' => $plan->id,
                    'periodo' => $periodo,
                    'precio_pactado_centimos' => $plan->precio($periodo),
                ]);

            if ($filas === 0) {
                return false;
            }

            $municipalidad->forceFill([
                'plan_id' => $plan->id,
                'periodo' => $periodo,
                'precio_pactado_centimos' => $plan->precio($periodo),
            ])->syncOriginal();

            $this->auditor->registrar('municipalidad.plan_cambiado', $municipalidad, [
                'origen' => 'solicitud',
                'antes' => $antes,
                'despues' => $this->valoresDelPlan($municipalidad),
            ]);

            return true;
        });
    }

    /**
     * @return array{plan_id: int, periodo: string, precio_pactado_centimos: int}
     */
    private function valoresDelPlan(Municipalidad $municipalidad): array
    {
        return [
            'plan_id' => $municipalidad->plan_id,
            'periodo' => $municipalidad->periodo->value,
            'precio_pactado_centimos' => $municipalidad->precio_pactado_centimos,
        ];
    }
}
