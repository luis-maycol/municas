<?php

namespace App\Services;

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Models\Convocatoria;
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
 * Las convocatorias activas las cuenta `puedePublicarConvocatoria()` con la misma regla del
 * bloqueo sobre la municipalidad (R-66, R-77).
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
     * Cuentan las convocatorias publicadas, en postulación, cerradas y en evaluación (FR-020,
     * R-77); los borradores y los estados finales no. Se llama dentro de la transacción de
     * `PublicarConvocatoria`, que ya bloqueó la fila de la municipalidad, para que dos
     * publicaciones simultáneas no superen el límite.
     */
    public function puedePublicarConvocatoria(Municipalidad $municipalidad): bool
    {
        return $this->convocatoriasEnUso($municipalidad) < $this->planDe($municipalidad)->max_convocatorias_activas;
    }

    /**
     * Motivo del rechazo al publicar: da el límite, no el nombre del plan (FR-020).
     */
    public function motivoDeRechazoConvocatorias(Municipalidad $municipalidad): string
    {
        $maximo = $this->planDe($municipalidad)->max_convocatorias_activas;
        $convocatorias = $maximo === 1 ? '1 convocatoria activa' : "{$maximo} convocatorias activas";

        return "Se alcanzó el límite de {$convocatorias} del plan: cuentan las publicadas, en postulación, cerradas y en evaluación. Para publicar otra, debe terminar o cancelarse una, o pedirse un plan mayor al Súper Admin.";
    }

    /**
     * Uso del límite de convocatorias activas para el panel de RRHH, sin el nombre del plan.
     *
     * @return array{maximo: int, en_uso: int, puede_publicar: bool}
     */
    public function resumenDeConvocatorias(Municipalidad $municipalidad): array
    {
        $maximo = $this->planDe($municipalidad)->max_convocatorias_activas;
        $enUso = $this->convocatoriasEnUso($municipalidad);

        return [
            'maximo' => $maximo,
            'en_uso' => $enUso,
            'puede_publicar' => $enUso < $maximo,
        ];
    }

    /**
     * Criterio único de las convocatorias que cuentan para el plan; también lo usa
     * `MetricasDeUso`. Es la columna `estado` guardada: los estados que cuentan son los mismos en
     * el estado efectivo y los finales solo se alcanzan por acciones (R-77).
     *
     * @template TConsulta of BuilderContract
     *
     * @param  TConsulta  $consulta  consulta o relación sobre `convocatorias`
     * @return TConsulta
     */
    public function soloConvocatoriasActivas(BuilderContract $consulta): BuilderContract
    {
        $consulta->whereIn('estado', array_values(array_filter(
            EstadoConvocatoria::cases(),
            fn (EstadoConvocatoria $estado): bool => $estado->cuentaParaElLimite(),
        )));

        return $consulta;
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

    private function convocatoriasEnUso(Municipalidad $municipalidad): int
    {
        return $this->soloConvocatoriasActivas(Convocatoria::query()->useWritePdo()->where('tenant_id', $municipalidad->id))->count();
    }

    private function planDe(Municipalidad $municipalidad): Plan
    {
        return Plan::query()->useWritePdo()->findOrFail($municipalidad->plan_id);
    }
}
