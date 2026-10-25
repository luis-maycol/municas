<?php

namespace App\Services;

use App\Enums\Rol;
use App\Models\Municipalidad;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Métricas de uso por municipalidad para el Súper Admin (FR-016, R-08, R-20). Solo lee
 * columnas de la entidad y agregados (`COUNT` y la suma de bytes que ya guarda
 * `almacenamiento_usado_bytes`): nunca datos de postulantes ni de expedientes.
 *
 * Son consultas de lectura que no deciden estado: van a la réplica (Regla 6). Los límites de
 * las altas se validan contra el Primary en `LimitesDelPlan`.
 *
 * - `usuarios`: personal activo (RRHH y evaluadores sin desactivar).
 * - `convocatorias_activas`: 0 hasta que la feature de convocatorias exista y se cuente aquí.
 */
class MetricasDeUso
{
    /**
     * @return array{usuarios: int, convocatorias_activas: int, almacenamiento_bytes: int, plan: array{nombre: string, max_usuarios: int, max_convocatorias_activas: int, max_almacenamiento_mb: int}}
     */
    public function porMunicipalidad(Municipalidad $municipalidad): array
    {
        return $this->porMunicipalidades(new Collection([$municipalidad]))[$municipalidad->id];
    }

    /**
     * Las mismas métricas para varias municipalidades con una sola consulta de conteo.
     *
     * @param  Collection<int, Municipalidad>  $municipalidades
     * @return array<int, array{usuarios: int, convocatorias_activas: int, almacenamiento_bytes: int, plan: array{nombre: string, max_usuarios: int, max_convocatorias_activas: int, max_almacenamiento_mb: int}}>
     */
    public function porMunicipalidades(Collection $municipalidades): array
    {
        $municipalidades->load('plan:id,nombre,max_usuarios,max_convocatorias_activas,max_almacenamiento_mb');
        $municipalidades->loadCount(['personal as usuarios_activos' => fn (Relation $consulta): Relation => $consulta
            ->whereIn('rol', [Rol::Rrhh, Rol::Evaluador])
            ->whereNull('desactivado_en')]);

        $metricas = [];

        foreach ($municipalidades as $municipalidad) {
            $metricas[$municipalidad->id] = [
                'usuarios' => (int) $municipalidad->getAttribute('usuarios_activos'),
                'convocatorias_activas' => 0,
                'almacenamiento_bytes' => $municipalidad->almacenamiento_usado_bytes,
                'plan' => [
                    'nombre' => $municipalidad->plan->nombre,
                    'max_usuarios' => $municipalidad->plan->max_usuarios,
                    'max_convocatorias_activas' => $municipalidad->plan->max_convocatorias_activas,
                    'max_almacenamiento_mb' => $municipalidad->plan->max_almacenamiento_mb,
                ],
            ];
        }

        return $metricas;
    }
}
