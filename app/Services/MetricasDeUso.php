<?php

namespace App\Services;

use App\Models\Municipalidad;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Collection;

/**
 * Métricas de uso por municipalidad para el Súper Admin y «Mi plan» (FR-016, R-08, R-20). Solo
 * lee columnas de la entidad y agregados (`COUNT` y la suma de bytes de `UsoDeAlmacenamiento`,
 * feature 005, R-92): nunca datos de postulantes ni de expedientes.
 *
 * Son consultas de lectura que no deciden estado: van a la réplica (Regla 6). Los límites de
 * las altas se validan contra el Primary en `LimitesDelPlan`.
 *
 * - `usuarios`: la misma cifra que limita las altas en `LimitesDelPlan` (FR-005), con su
 *   desglose: `usuarios_activos` (personal sin desactivar) más `invitaciones_pendientes`
 *   (pendientes y sin vencer). Los criterios son los de `LimitesDelPlan`, no una copia.
 * - `convocatorias_activas`: publicadas, en postulación, cerradas y en evaluación, con el
 *   criterio `soloConvocatoriasActivas()` de `LimitesDelPlan`, la misma cifra que limita
 *   publicar (FR-020, R-77).
 *
 * @phpstan-type Metricas array{usuarios: int, usuarios_activos: int, invitaciones_pendientes: int, convocatorias_activas: int, almacenamiento_bytes: int, plan: array{nombre: string, max_usuarios: int, max_convocatorias_activas: int, max_almacenamiento_mb: int}}
 */
class MetricasDeUso
{
    private const BYTES_POR_MB = 1024 * 1024;

    public function __construct(
        private readonly LimitesDelPlan $limitesDelPlan,
        private readonly UsoDeAlmacenamiento $usoDeAlmacenamiento,
    ) {}

    /**
     * @return Metricas
     */
    public function porMunicipalidad(Municipalidad $municipalidad): array
    {
        return $this->porMunicipalidades(new Collection([$municipalidad]))[$municipalidad->id];
    }

    /**
     * Las mismas métricas para varias municipalidades con una sola consulta de conteo.
     *
     * @param  Collection<int, Municipalidad>  $municipalidades
     * @return array<int, Metricas>
     */
    public function porMunicipalidades(Collection $municipalidades): array
    {
        $municipalidades->load('plan:id,nombre,max_usuarios,max_convocatorias_activas,max_almacenamiento_mb');
        $municipalidades->loadCount([
            'personal as usuarios_activos' => fn ($consulta) => $this->limitesDelPlan->soloPersonalActivo($consulta),
            'invitaciones as invitaciones_pendientes' => fn ($consulta) => $this->limitesDelPlan->soloInvitacionesVigentes($consulta),
            'convocatorias as convocatorias_activas' => fn ($consulta) => $this->limitesDelPlan->soloConvocatoriasActivas($consulta),
        ]);

        $bytes = $this->usoDeAlmacenamiento->porMunicipalidades($municipalidades);
        $metricas = [];

        foreach ($municipalidades as $municipalidad) {
            $activos = (int) $municipalidad->getAttribute('usuarios_activos');
            $pendientes = (int) $municipalidad->getAttribute('invitaciones_pendientes');

            $metricas[$municipalidad->id] = [
                'usuarios' => $activos + $pendientes,
                'usuarios_activos' => $activos,
                'invitaciones_pendientes' => $pendientes,
                'convocatorias_activas' => (int) $municipalidad->getAttribute('convocatorias_activas'),
                'almacenamiento_bytes' => $bytes[$municipalidad->id] ?? 0,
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

    /**
     * Límites del plan `$plan` que el uso actual de la municipalidad ya supera (FR-028, FR-029),
     * con las mismas cifras que `porMunicipalidad()` y, por tanto, que `LimitesDelPlan`. Igualar
     * el límite no lo supera: solo impide nuevas altas. `$metricas` evita volver a contar cuando
     * ya se calcularon en lote con `porMunicipalidades()`.
     *
     * @param  Metricas|null  $metricas
     * @return list<'usuarios'|'convocatorias_activas'|'almacenamiento'>
     */
    public function limitesSuperados(Municipalidad $municipalidad, Plan $plan, ?array $metricas = null): array
    {
        $metricas ??= $this->porMunicipalidad($municipalidad);
        $superados = [];

        if ($metricas['usuarios'] > $plan->max_usuarios) {
            $superados[] = 'usuarios';
        }

        if ($metricas['convocatorias_activas'] > $plan->max_convocatorias_activas) {
            $superados[] = 'convocatorias_activas';
        }

        if ($metricas['almacenamiento_bytes'] > $plan->max_almacenamiento_mb * self::BYTES_POR_MB) {
            $superados[] = 'almacenamiento';
        }

        return $superados;
    }
}
