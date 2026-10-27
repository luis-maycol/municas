<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\BloqueoDeAcceso;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Lleva la cuenta de fallos consecutivos del login y del desafío de doble factor para
 * `BloqueoDeAcceso`; un acceso exitoso la reinicia (FR-014c, R-15).
 */
class ContarIntentosDeAcceso
{
    public function __construct(private readonly BloqueoDeAcceso $bloqueo) {}

    /**
     * Solo el formulario de login: la confirmación de contraseña no cuenta como acceso.
     */
    public function handleFallo(Failed $event): void
    {
        if (request()->routeIs('login.store')) {
            $this->bloqueo->registrarFallo(BloqueoDeAcceso::LOGIN, BloqueoDeAcceso::claveDeLogin(request()));
        }
    }

    public function handleFalloDeDobleFactor(TwoFactorAuthenticationFailed $event): void
    {
        $this->bloqueo->registrarFallo(BloqueoDeAcceso::DESAFIO, BloqueoDeAcceso::claveDeDesafio(request()));
    }

    public function handleAcceso(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->bloqueo->reiniciar($event->user, (string) request()->ip());
        }
    }
}
