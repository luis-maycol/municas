<?php

namespace App\Notifications;

use App\Jobs\Concerns\ConTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al correo anterior de que el correo de la cuenta cambió (FR-010b). Se envía a esa
 * dirección como destinatario anónimo: la cuenta ya tiene el correo nuevo.
 */
class CorreoAnteriorCambiado extends Notification implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    public function __construct()
    {
        $this->contextoGlobal = true;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('El correo de tu cuenta MuniCAS cambió')
            ->greeting('Hola:')
            ->line('El correo de tu cuenta de postulante de MuniCAS se cambió y este correo ya no sirve para iniciar sesión.')
            ->line('Si no reconoces este cambio, responde a este correo para que revisemos tu cuenta.');
    }
}
