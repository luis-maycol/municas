<?php

namespace App\Notifications;

use App\Jobs\Concerns\ConTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Resultado de una solicitud de corrección de identidad, con la observación del Súper Admin
 * si la hay (FR-010a).
 */
class CorreccionIdentidadResuelta extends Notification implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    public function __construct(
        public readonly string $campo,
        public readonly bool $aprobada,
        public readonly ?string $observacion,
    ) {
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
        $mensaje = (new MailMessage)
            ->subject($this->aprobada ? 'Corregimos tus datos' : 'Tu solicitud de corrección no procede')
            ->greeting('Hola:')
            ->line($this->aprobada
                ? "Aprobamos tu solicitud: tu {$this->campo} ya figura corregido en tu perfil."
                : "Revisamos tu solicitud para corregir tu {$this->campo} y no procede.");

        if ($this->observacion !== null && $this->observacion !== '') {
            $mensaje->line("Observación: {$this->observacion}");
        }

        return $mensaje;
    }
}
