<?php

namespace App\Policies;

use App\Models\Postulante;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * El perfil del postulante es de su dueño: ni el personal ni el Súper Admin lo ven desde
 * aquí (FR-013, FR-016). `postular` se registra también como gate y lo usará la feature de
 * postulaciones (FR-012, R-09).
 */
class PostulantePolicy
{
    public function view(User $user, Postulante $postulante): bool
    {
        return $this->esDuenio($user, $postulante);
    }

    public function update(User $user, Postulante $postulante): bool
    {
        return $this->esDuenio($user, $postulante);
    }

    /**
     * Sin correo verificado puede entrar y editar su perfil, pero no postular (FR-012).
     */
    public function postular(User $user): Response
    {
        if (! $user->esPostulante()) {
            return Response::deny('Solo una cuenta de postulante puede postular a una convocatoria.');
        }

        if ($user->email_verified_at === null) {
            return Response::deny('Antes de postular debes verificar tu correo: abre el enlace que te enviamos al registrarte. Si no lo encuentras, revisa la carpeta de spam o pide un enlace nuevo en la página de verificación de correo.');
        }

        return Response::allow();
    }

    private function esDuenio(User $user, Postulante $postulante): bool
    {
        return $user->esPostulante() && $postulante->user_id === $user->id;
    }
}
