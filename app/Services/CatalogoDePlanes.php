<?php

namespace App\Services;

use App\Enums\PeriodoContratado;
use App\Models\Plan;

/**
 * Único lugar que arma los datos públicos de un plan para la landing y «Mi plan» (FR-012,
 * FR-012a, R-24). Es una lectura de catálogo: puede ir a la réplica.
 *
 * @phpstan-type PrecioPublico array{centimos: int, ahorro_porcentaje: int|null}
 * @phpstan-type PlanPublico array{
 *     id: int,
 *     nombre: string,
 *     descripcion: string,
 *     recomendado: bool,
 *     max_usuarios: int,
 *     max_convocatorias_activas: int,
 *     max_almacenamiento_mb: int,
 *     precios: array{mensual: PrecioPublico, trimestral: PrecioPublico, anual: PrecioPublico},
 * }
 */
class CatalogoDePlanes
{
    /**
     * Planes visibles por `orden` y, en empate, por `id`.
     *
     * @return list<PlanPublico>
     */
    public function visibles(): array
    {
        return array_values(Plan::query()
            ->where('visible', true)
            ->orderBy('orden')
            ->orderBy('id')
            ->get()
            ->map(fn (Plan $plan): array => [
                'id' => $plan->id,
                'nombre' => $plan->nombre,
                'descripcion' => $plan->descripcion,
                'recomendado' => $plan->recomendado,
                'max_usuarios' => $plan->max_usuarios,
                'max_convocatorias_activas' => $plan->max_convocatorias_activas,
                'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
                'precios' => [
                    'mensual' => $this->precioPublico($plan, PeriodoContratado::Mensual),
                    'trimestral' => $this->precioPublico($plan, PeriodoContratado::Trimestral),
                    'anual' => $this->precioPublico($plan, PeriodoContratado::Anual),
                ],
            ])
            ->all());
    }

    /**
     * Porcentaje entero que se ahorra frente a pagar mes a mes el mismo tiempo; nulo en el
     * periodo mensual o si no hay ahorro real.
     */
    public function ahorro(Plan $plan, PeriodoContratado $periodo): ?int
    {
        if ($periodo === PeriodoContratado::Mensual) {
            return null;
        }

        $mesAMes = $plan->precio_mensual_centimos * $periodo->meses();
        $ahorro = intdiv(100 * ($mesAMes - $plan->precio($periodo)), $mesAMes);

        return $ahorro > 0 ? $ahorro : null;
    }

    /**
     * @return PrecioPublico
     */
    private function precioPublico(Plan $plan, PeriodoContratado $periodo): array
    {
        return [
            'centimos' => $plan->precio($periodo),
            'ahorro_porcentaje' => $this->ahorro($plan, $periodo),
        ];
    }
}
