<?php

namespace App\Policies;

use App\Models\SolicitudDemo;
use App\Models\User;

/**
 * Las solicitudes de demo son datos de plataforma: solo el Súper Admin las ve, atiende,
 * descarta o anonimiza (FR-020, FR-020a, FR-022a).
 */
class SolicitudDemoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->esSuperAdmin();
    }

    public function atender(User $user, SolicitudDemo $solicitud): bool
    {
        return $user->esSuperAdmin();
    }

    public function descartar(User $user, SolicitudDemo $solicitud): bool
    {
        return $user->esSuperAdmin();
    }

    public function anonimizar(User $user, SolicitudDemo $solicitud): bool
    {
        return $user->esSuperAdmin();
    }
}
