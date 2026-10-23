<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\User;

/**
 * Usuarios de personal de una municipalidad: solo los consulta su RRHH (FR-008, FR-015). Las
 * habilidades de escritura se completan en US3 y US5. Si el `tenant_id` no coincide, el
 * controlador ya respondió 404 por el Global Scope; la Policy vuelve a compararlo (Regla 1).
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

    private function esRrhhDe(User $user, int $tenantId): bool
    {
        return $user->rol === Rol::Rrhh && $user->tenant_id === $tenantId;
    }
}
