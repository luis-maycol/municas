<?php

namespace App\Actions\Invitaciones;

use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reemite una invitación: en la misma transacción marca `reemplazada` la `pendiente` del
 * mismo `(tenant_id, email)` y emite otra, de modo que solo queda una pendiente (R-04).
 * El correo con el nuevo enlace se encola tras el commit.
 */
class ReemplazarInvitacion
{
    public function __construct(private readonly EmitirInvitacion $emitirInvitacion) {}

    public function ejecutar(Municipalidad $municipalidad, string $email, string $nombre, Rol $rol): Invitacion
    {
        $email = Str::lower(trim($email));

        return DB::transaction(function () use ($municipalidad, $email, $nombre, $rol): Invitacion {
            Invitacion::query()
                ->where('tenant_id', $municipalidad->id)
                ->where('email', $email)
                ->where('estado', EstadoInvitacion::Pendiente)
                ->update(['estado' => EstadoInvitacion::Reemplazada]);

            return $this->emitirInvitacion->ejecutar($municipalidad, $email, $nombre, $rol);
        });
    }
}
