<?php

namespace App\Actions\Usuarios;

use App\Enums\Rol;
use App\Models\User;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Cambia el rol de un usuario de personal entre `rrhh` y `evaluador` (FR-008, FR-009). Igual
 * que `DesactivarUsuario`, bloquea con `lockForUpdate()` los RRHH activos del tenant antes de
 * decidir, para que la municipalidad nunca quede sin administrador (R-12).
 */
class AsignarRol
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @throws ValidationException si el usuario es el último RRHH activo y deja de serlo
     */
    public function ejecutar(User $usuario, Rol $rol): User
    {
        if (! $rol->esPersonal()) {
            throw new InvalidArgumentException('Solo se asigna un rol de personal (RRHH o evaluador).');
        }

        return DB::transaction(function () use ($usuario, $rol): User {
            $rrhhActivos = DesactivarUsuario::bloquearRrhhActivos((int) $usuario->tenant_id);
            $usuario->refresh();
            $rolAnterior = $usuario->rol;

            if ($rolAnterior === $rol) {
                return $usuario;
            }

            if ($rolAnterior === Rol::Rrhh && $usuario->estaActivo() && $rrhhActivos->diff([$usuario->id])->isEmpty()) {
                throw ValidationException::withMessages(['usuario' => DesactivarUsuario::MENSAJE_ULTIMO_ADMINISTRADOR]);
            }

            $usuario->forceFill(['rol' => $rol])->save();

            $this->auditor->registrar('usuario.rol_cambiado', $usuario, [
                'antes' => $rolAnterior->value,
                'despues' => $rol->value,
            ]);

            return $usuario;
        });
    }
}
