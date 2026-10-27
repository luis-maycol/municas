<?php

namespace Tests\Feature\Aislamiento\Soporte;

use Illuminate\Notifications\Notification;

/**
 * Canal de prueba: hace lo mismo que TrabajoDePrueba para comparar colas y notificaciones.
 */
class CanalDePrueba
{
    public function send(object $notifiable, Notification $notification): void
    {
        TrabajoDePrueba::tocarInvitaciones();
    }
}
