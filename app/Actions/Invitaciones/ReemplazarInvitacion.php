<?php

namespace App\Actions\Invitaciones;

use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Services\LimitesDelPlan;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reemite una invitación: en la misma transacción marca `reemplazada` la `pendiente` del
 * mismo `(tenant_id, email)` y emite otra, de modo que solo queda una pendiente (R-04).
 * El correo con el nuevo enlace se encola tras el commit.
 *
 * Si no hay una pendiente vigente que reemplazar (estaba vencida), la nueva suma al límite de
 * usuarios del plan (FR-005, R-08): se trata como un alta, con `lockForUpdate()` sobre la fila
 * de la `Municipalidad` y `LimitesDelPlan`. Si la reemplazada sigue vigente, el total no
 * cambia y no se valida. Vale igual para RRHH y para el Súper Admin.
 */
class ReemplazarInvitacion
{
    public function __construct(
        private readonly EmitirInvitacion $emitirInvitacion,
        private readonly LimitesDelPlan $limites,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException si la nueva invitación superaría el límite del plan
     */
    public function ejecutar(Municipalidad $municipalidad, string $email, string $nombre, Rol $rol): Invitacion
    {
        $email = Str::lower(trim($email));

        return DB::transaction(function () use ($municipalidad, $email, $nombre, $rol): Invitacion {
            $pendientes = Invitacion::query()
                ->where('tenant_id', $municipalidad->id)
                ->where('email', $email)
                ->where('estado', EstadoInvitacion::Pendiente);

            $reemplazaUnaVigente = (clone $pendientes)
                ->where('vence_en', '>', $this->reloj->expresionAhora())
                ->exists();

            if (! $reemplazaUnaVigente) {
                $bloqueada = Municipalidad::query()->lockForUpdate()->findOrFail($municipalidad->id);

                if (! $this->limites->puedeCrearUsuario($bloqueada)) {
                    throw ValidationException::withMessages(['plan' => $this->limites->motivoDeRechazo($bloqueada)]);
                }
            }

            $pendientes->update(['estado' => EstadoInvitacion::Reemplazada]);

            return $this->emitirInvitacion->ejecutar($municipalidad, $email, $nombre, $rol);
        });
    }
}
