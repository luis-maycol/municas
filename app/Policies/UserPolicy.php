<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\User;

/**
 * Usuarios de personal de una municipalidad: solo los consulta y administra su RRHH (FR-008,
 * FR-009, FR-015); el doble factor lo restablece un rol superior (FR-014a). Si el `tenant_id` no
 * coincide, el controlador ya respondió 404 por el Global Scope; la Policy vuelve a
 * compararlo (Regla 1). La regla del último administrador la aplican las acciones, que
 * bloquean las filas en una transacción (R-12).
 */
class UserPolicy
{
    public function viewAny(User $user, Municipalidad $municipalidad): bool
    {
        return $this->esRrhhDe($user, $municipalidad->id);
    }

    public function view(User $user, User $usuario): bool
    {
        return $usuario->tenant_id !== null && $this->esRrhhDe($user, $usuario->tenant_id);
    }

    public function create(User $user, Municipalidad $municipalidad): bool
    {
        return $this->esRrhhDe($user, $municipalidad->id);
    }

    public function update(User $user, User $usuario): bool
    {
        return $this->administraA($user, $usuario);
    }

    /**
     * Nadie se desactiva a sí mismo (FR-009).
     */
    public function desactivar(User $user, User $usuario): bool
    {
        return $user->id !== $usuario->id && $this->administraA($user, $usuario);
    }

    public function reactivar(User $user, User $usuario): bool
    {
        return $this->administraA($user, $usuario);
    }

    /**
     * RRHH restablece al personal de su municipalidad (evaluadores y otros RRHH); el Súper Admin,
     * a los RRHH y a otros Súper Admin. Nadie restablece su propio doble factor (FR-014a, R-05).
     */
    public function restablecerDobleFactor(User $user, User $usuario): bool
    {
        if ($user->id === $usuario->id) {
            return false;
        }

        if ($user->esSuperAdmin()) {
            return in_array($usuario->rol, [Rol::Rrhh, Rol::SuperAdmin], true);
        }

        return $this->administraA($user, $usuario);
    }

    /**
     * Solo cuentas de personal: el postulante y el Súper Admin no tienen municipalidad.
     */
    private function administraA(User $user, User $usuario): bool
    {
        return $usuario->tenant_id !== null && $usuario->esPersonal() && $this->esRrhhDe($user, $usuario->tenant_id);
    }

    private function esRrhhDe(User $user, int $tenantId): bool
    {
        return $user->rol === Rol::Rrhh && $user->tenant_id === $tenantId;
    }
}
