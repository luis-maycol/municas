<?php

namespace App\Notifications;

use App\Jobs\Concerns\ConTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo con el que el Súper Admin valida con el postulante la corrección que pidió antes de
 * resolverla (FR-010a). Lleva datos de identidad: la carga de la cola va cifrada.
 */
class ValidacionCorreccionIdentidad extends Notification implements ShouldBeEncrypted, ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    public function __construct(
        public readonly string $campo,
        public readonly string $valorSolicitado,
        public readonly string $consulta,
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
        return (new MailMessage)
            ->subject('Validación de tu solicitud de corrección de datos')
            ->greeting('Hola:')
            ->line("Estamos revisando tu solicitud para corregir tu {$this->campo}.")
            ->line("Valor que solicitaste: {$this->valorSolicitado}")
            ->line("Consulta de MuniCAS: {$this->consulta}")
            ->line('Responde a este correo para que podamos resolver tu solicitud.');
    }
}
