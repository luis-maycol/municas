<?php

namespace App\Services;

use App\Enums\PeriodoContratado;
use App\Models\Plan;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Único lugar que arma los datos públicos de un plan para la landing y «Mi plan» (FR-012,
 * FR-012a, R-24). Es una lectura de catálogo: puede ir a la réplica. Solo la landing lo lee
 * desde la caché (spec 003, FR-040 a FR-043, R-53).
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
        return $this->leer(desdeElPrimario: false);
    }

    /**
     * Los mismos planes que `visibles()`, desde la caché (FR-040). Si falta, se rellena con
     * datos del Primary y vence como red de seguridad; cada cambio de plan la borra después del
     * commit (FR-041). Una falla de la caché al leer o al guardar no llega al visitante: se
     * reporta y los planes salen de MySQL (FR-042). La caché se puede apagar para medir
     * (FR-043). No usa `Cache::remember`, que mezclaría los errores de la caché con los de la
     * consulta.
     *
     * @return list<PlanPublico>
     */
    public function visiblesParaLanding(): array
    {
        if (! config('municas.cache_planes')) {
            return $this->visibles();
        }

        try {
            $enCache = Cache::get($this->claveDeCache());
        } catch (Throwable $falla) {
            report($falla);

            return $this->leer(desdeElPrimario: true);
        }

        if (is_array($enCache)) {
            /** @var list<PlanPublico> $enCache */
            return $enCache;
        }

        $planes = $this->leer(desdeElPrimario: true);

        try {
            Cache::put($this->claveDeCache(), $planes, (int) config('municas.cache_planes_segundos'));
        } catch (Throwable $falla) {
            report($falla);
        }

        return $planes;
    }

    /**
     * Borra el catálogo en caché. Se llama después del commit de cada cambio de plan
     * (FR-041). Si la caché no responde, se reporta y el vencimiento acota el dato viejo.
     */
    public function olvidarCache(): void
    {
        try {
            Cache::forget($this->claveDeCache());
        } catch (Throwable $falla) {
            report($falla);
        }
    }

    /**
     * Una clave por versión desplegada (nombre de su carpeta): una versión nueva nunca lee un
     * catálogo guardado con otra estructura (caso límite de la spec 003, R-53).
     */
    private function claveDeCache(): string
    {
        return 'catalogo-planes:'.basename(base_path());
    }

    /**
     * @return list<PlanPublico>
     */
    private function leer(bool $desdeElPrimario): array
    {
        $consulta = Plan::query();

        if ($desdeElPrimario) {
            $consulta->useWritePdo();
        }

        return array_values($consulta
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
