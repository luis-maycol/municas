<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\User;

/**
 * Emite y reemite invitaciones el RRHH de la misma municipalidad o el Súper Admin. Si el
 * `tenant_id` no coincide, el controlador responde 404 antes de consultar la Policy (FR-015).
 */
class InvitacionPolicy
{
    public function create(User $user, Municipalidad $municipalidad): bool
    {
        return $user->esSuperAdmin() || $this->esRrhhDe($user, $municipalidad->id);
    }

    public function reemitir(User $user, Invitacion $invitacion): bool
    {
        return $user->esSuperAdmin() || $this->esRrhhDe($user, $invitacion->tenant_id);
    }

    private function esRrhhDe(User $user, int $tenantId): bool
    {
        return $user->rol === Rol::Rrhh && $user->tenant_id === $tenantId;
    }
}
