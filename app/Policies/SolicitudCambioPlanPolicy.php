<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\SolicitudCambioPlan;
use App\Models\User;

/**
 * Solicitudes de cambio de plan (FR-023 a FR-032, R-25). Las envía y retira el RRHH de la
 * misma municipalidad; las lista y resuelve el Súper Admin. Una solicitud de otra
 * municipalidad ya respondió 404 por el Global Scope antes de llegar aquí; la Policy vuelve a
 * comparar el `tenant_id` (Regla 1).
 */
class SolicitudCambioPlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->esSuperAdmin();
    }

    public function create(User $user, Municipalidad $municipalidad): bool
    {
        return $this->esRrhhDe($user, $municipalidad->id);
    }

    public function retirar(User $user, SolicitudCambioPlan $solicitud): bool
    {
        return $this->esRrhhDe($user, $solicitud->tenant_id);
    }

    public function resolver(User $user, SolicitudCambioPlan $solicitud): bool
    {
        return $user->esSuperAdmin();
    }

    private function esRrhhDe(User $user, int $tenantId): bool
    {
        return $user->rol === Rol::Rrhh && $user->tenant_id === $tenantId;
    }
}
