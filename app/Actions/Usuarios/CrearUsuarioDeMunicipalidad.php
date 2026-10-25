<?php

namespace App\Actions\Usuarios;

use App\Actions\Invitaciones\EmitirInvitacion;
use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Services\LimitesDelPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RRHH da de alta a un usuario de su municipalidad emitiéndole una invitación (FR-005,
 * FR-008, R-08). La transacción bloquea con `lockForUpdate()` la fila de la `Municipalidad`
 * en el Primary antes de contar el uso del plan: dos altas simultáneas de la misma
 * municipalidad se serializan y no superan `max_usuarios`. El bloqueo no toca convocatorias,
 * así que no contradice el Principio II.
 */
class CrearUsuarioDeMunicipalidad
{
    public function __construct(
        private readonly LimitesDelPlan $limites,
        private readonly EmitirInvitacion $emitirInvitacion,
    ) {}

    /**
     * @throws ValidationException si el plan ya alcanzó su límite de usuarios
     */
    public function ejecutar(Municipalidad $municipalidad, string $email, string $nombre, Rol $rol): Invitacion
    {
        return DB::transaction(function () use ($municipalidad, $email, $nombre, $rol): Invitacion {
            $bloqueada = Municipalidad::query()->lockForUpdate()->findOrFail($municipalidad->id);

            if (! $this->limites->puedeCrearUsuario($bloqueada)) {
                throw ValidationException::withMessages(['plan' => $this->limites->motivoDeRechazo($bloqueada)]);
            }

            return $this->emitirInvitacion->ejecutar($bloqueada, $email, $nombre, $rol);
        });
    }
}
