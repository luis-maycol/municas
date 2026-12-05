<?php

namespace App\Notifications;

use App\Jobs\Concerns\ConTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Resultado de una solicitud de eliminación de cuenta (FR-019). Si se aprobó, se envía al
 * correo guardado antes de anonimizar, como destinatario anónimo (R-18).
 */
class EliminacionCuentaResuelta extends Notification implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    public function __construct(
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
        $mensaje = (new MailMessage)->greeting('Hola:');

        if ($this->aprobada) {
            $mensaje->subject('Eliminamos tu cuenta de MuniCAS')
                ->line('Atendimos tu solicitud: tu cuenta quedó anonimizada y ya no puedes iniciar sesión.')
                ->line('Eliminamos de la aplicación los datos de tu perfil, tu formación, tu experiencia y tus borradores sin enviar.')
                ->line('Las postulaciones que enviaste quedan bloqueadas: solo las ve quien las necesita para el concurso y la auditoría, y se eliminan al cumplir el plazo de conservación del proceso.')
                ->line('Las copias de respaldo cifradas de lo eliminado se eliminan automáticamente en un máximo de 30 días.');
        } else {
            $mensaje->subject('Tu solicitud de eliminación de cuenta no procede')
                ->line('Revisamos tu solicitud para eliminar tu cuenta y no procede por ahora. Tu cuenta sigue activa.');
        }

        if ($this->observacion !== null && $this->observacion !== '') {
            $mensaje->line("Observación: {$this->observacion}");
        }

        return $mensaje;
    }
}
