<?php

namespace App\Services;

use App\Contracts\PostulacionesDelPeriodo;
use App\Enums\EstadoMunicipalidad;
use App\Enums\EstadoSolicitud;
use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\EstadoSolicitudDemo;
use App\Enums\PeriodoContratado;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\SolicitudDemo;
use App\Models\SolicitudEliminacionCuenta;
use Illuminate\Database\Eloquent\Builder;

/**
 * Indicadores del resumen del Súper Admin (FR-033 a FR-036, R-29). Solo agregados y datos de
 * entidades: nunca datos de postulantes ni de quien pidió una demo (FR-035).
 *
 * Son lecturas que no deciden estado: van a la réplica (Regla 6). La hora solo se pide al
 * Primary para fijar los límites del mes (FR-036).
 *
 * @phpstan-type Indicadores array{activas: int, suspendidas: int, de_baja: int, postulaciones_mes: int, pendientes: array{correcciones: int, eliminaciones: int, cambios_plan: int, demos: int}, ingreso_anual_estimado_centimos: int, distribucion: list<array{plan: string, municipalidades: int}>}
 */
class ResumenDePlataforma
{
    /**
     * Zona horaria del mes calendario del resumen (FR-036).
     */
    private const ZONA_HORARIA = 'America/Lima';

    public function __construct(
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly PostulacionesDelPeriodo $postulaciones,
    ) {}

    /**
     * @return Indicadores
     */
    public function indicadores(): array
    {
        $porEstado = $this->conteosPorEstado();

        return [
            'activas' => $porEstado[EstadoMunicipalidad::Activa->value] ?? 0,
            'suspendidas' => $porEstado[EstadoMunicipalidad::Suspendida->value] ?? 0,
            'de_baja' => $porEstado[EstadoMunicipalidad::DeBaja->value] ?? 0,
            'postulaciones_mes' => $this->postulacionesDelMes(),
            'pendientes' => [
                'correcciones' => SolicitudCorreccionIdentidad::query()->where('estado', EstadoSolicitud::Pendiente)->count(),
                'eliminaciones' => SolicitudEliminacionCuenta::query()->where('estado', EstadoSolicitud::Pendiente)->count(),
                'cambios_plan' => SolicitudCambioPlan::query()->where('estado', EstadoSolicitudCambioPlan::Pendiente)->count(),
                'demos' => SolicitudDemo::query()->where('estado', EstadoSolicitudDemo::Pendiente)->count(),
            ],
            'ingreso_anual_estimado_centimos' => $this->ingresoAnualEstimado(),
            'distribucion' => $this->distribucion(),
        ];
    }

    /**
     * Municipalidades por estado con una sola consulta de la columna `estado` (sin SQL crudo;
     * son cientos de filas como máximo).
     *
     * @return array<string, int>
     */
    private function conteosPorEstado(): array
    {
        return Municipalidad::query()
            ->toBase()
            ->pluck('estado')
            ->countBy(fn (mixed $estado): string => (string) $estado)
            ->all();
    }

    /**
     * Postulaciones del mes calendario en hora de Lima, con sus límites convertidos a UTC:
     * [inicio del mes, inicio del mes siguiente).
     */
    private function postulacionesDelMes(): int
    {
        $inicioDelMes = $this->reloj->ahora()->setTimezone(self::ZONA_HORARIA)->startOfMonth();

        return $this->postulaciones->contar($inicioDelMes->utc(), $inicioDelMes->addMonth()->utc());
    }

    /**
     * Σ precio pactado × pagos al año de cada periodo, solo de municipalidades activas (FR-034).
     */
    private function ingresoAnualEstimado(): int
    {
        $total = 0;

        foreach (PeriodoContratado::cases() as $periodo) {
            $suma = (int) $this->activas()->where('periodo', $periodo)->sum('precio_pactado_centimos');
            $total += $suma * $periodo->factorAnual();
        }

        return $total;
    }

    /**
     * Municipalidades activas por plan, en el orden de los planes; incluye los planes sin
     * ninguna.
     *
     * @return list<array{plan: string, municipalidades: int}>
     */
    private function distribucion(): array
    {
        return array_values(Plan::query()
            ->withCount(['municipalidades' => fn (Builder $consulta) => $consulta->where('estado', EstadoMunicipalidad::Activa)])
            ->orderBy('orden')
            ->orderBy('id')
            ->get(['id', 'nombre'])
            ->map(fn (Plan $plan): array => [
                'plan' => $plan->nombre,
                'municipalidades' => (int) $plan->getAttribute('municipalidades_count'),
            ])
            ->all());
    }

    /**
     * @return Builder<Municipalidad>
     */
    private function activas(): Builder
    {
        return Municipalidad::query()->where('estado', EstadoMunicipalidad::Activa);
    }
}
