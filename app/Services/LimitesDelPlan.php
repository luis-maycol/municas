<?php

namespace App\Services;

use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;

/**
 * Límites del plan de una municipalidad (FR-005, R-08). Solo bloquea altas: si el plan baja
 * por debajo del uso, lo existente se conserva.
 *
 * Las altas deciden estado, así que todo se lee del Primary (Regla 6). Quien consulte
 * `puedeCrearUsuario()` debe hacerlo dentro de una transacción que ya tomó `lockForUpdate()`
 * sobre la fila de la `Municipalidad`, para que dos altas simultáneas no superen el límite.
 * El bloqueo es sobre `municipalidades`, nunca sobre convocatorias (Principio II).
 *
 * El límite de almacenamiento no se controla aquí: el logo no consume almacenamiento del
 * plan y el control llega con la feature de expedientes.
 */
class LimitesDelPlan
{
    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    /**
     * Cuentan el personal activo y las invitaciones `pendiente` que aún no vencen; los
     * desactivados y las invitaciones usadas, reemplazadas o vencidas no cuentan.
     */
    public function puedeCrearUsuario(Municipalidad $municipalidad): bool
    {
        return $this->usuariosEnUso($municipalidad) < $this->planDe($municipalidad)->max_usuarios;
    }

    /**
     * Devuelve `true` hasta que exista la feature de convocatorias, que contará las
     * convocatorias publicadas, en postulación, cerradas y en evaluación.
     */
    public function puedeCrearConvocatoria(Municipalidad $municipalidad): bool
    {
        return true;
    }

    /**
     * Motivo en español del rechazo de un alta de usuario (crear o reactivar). Da el límite,
     * no el nombre del plan, que RRHH no lee.
     */
    public function motivoDeRechazo(Municipalidad $municipalidad): string
    {
        $plan = $this->planDe($municipalidad);

        return "Se alcanzó el límite de {$plan->max_usuarios} usuarios del plan: cuentan los usuarios activos y las invitaciones pendientes. Para invitar a alguien más, hay que desactivar a un usuario o pedir un plan mayor al Súper Admin.";
    }

    /**
     * Uso del límite de usuarios para mostrarlo en el panel de RRHH. No incluye el nombre del
     * plan: RRHH no lee datos del catálogo global (data-model.md §Aislamiento, T061).
     *
     * @return array{maximo: int, en_uso: int, puede_crear: bool}
     */
    public function resumenDeUsuarios(Municipalidad $municipalidad): array
    {
        $plan = $this->planDe($municipalidad);
        $enUso = $this->usuariosEnUso($municipalidad);

        return [
            'maximo' => $plan->max_usuarios,
            'en_uso' => $enUso,
            'puede_crear' => $enUso < $plan->max_usuarios,
        ];
    }

    /**
     * Criterio único del personal que cuenta para el plan; también lo usa `MetricasDeUso`, para
     * que el panel del Súper Admin muestre la misma cifra que limita las altas.
     *
     * @template TConsulta of BuilderContract
     *
     * @param  TConsulta  $consulta  consulta o relación sobre `users`
     * @return TConsulta
     */
    public function soloPersonalActivo(BuilderContract $consulta): BuilderContract
    {
        $consulta->whereIn('rol', [Rol::Rrhh, Rol::Evaluador])->whereNull('desactivado_en');

        return $consulta;
    }

    /**
     * Criterio único de las invitaciones que cuentan para el plan: `pendiente` y sin vencer
     * según la hora de la BD.
     *
     * @template TConsulta of BuilderContract
     *
     * @param  TConsulta  $consulta  consulta o relación sobre `invitaciones`
     * @return TConsulta
     */
    public function soloInvitacionesVigentes(BuilderContract $consulta): BuilderContract
    {
        $consulta->where('estado', EstadoInvitacion::Pendiente)->where('vence_en', '>', $this->reloj->expresionAhora());

        return $consulta;
    }

    private function usuariosEnUso(Municipalidad $municipalidad): int
    {
        $activos = $this->soloPersonalActivo(User::query()->useWritePdo()->where('tenant_id', $municipalidad->id))->count();

        $invitacionesPendientes = $this->soloInvitacionesVigentes(
            Invitacion::query()->useWritePdo()->where('tenant_id', $municipalidad->id),
        )->count();

        return $activos + $invitacionesPendientes;
    }

    private function planDe(Municipalidad $municipalidad): Plan
    {
        return Plan::query()->useWritePdo()->findOrFail($municipalidad->plan_id);
    }
}
