<?php

namespace App\Notifications;

use App\Jobs\Concerns\ConTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Enlace para confirmar el correo nuevo del postulante; el actual sigue vigente hasta que se
 * confirma (FR-010b). El token en claro existe solo aquí y la carga va cifrada. El
 * postulante es una cuenta global: contexto global declarado (FR-015a).
 */
class VerificarCorreoNuevo extends Notification implements ShouldBeEncrypted, ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    public function __construct(
        #[SensitiveParameter] public readonly string $token,
        public readonly int $minutosDeVigencia,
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
            ->subject('Confirma tu nuevo correo en MuniCAS')
            ->greeting('Hola:')
            ->line('Pediste usar este correo en tu cuenta de postulante de MuniCAS.')
            ->line('Inicia sesión y abre el enlace para confirmarlo. Hasta entonces seguirás usando tu correo actual.')
            ->action('Confirmar correo', route('postulante.perfil.correo.confirmar', ['token' => $this->token]))
            ->line("El enlace vence en {$this->minutosDeVigencia} minutos.")
            ->line('Si no pediste este cambio, ignora este correo.');
    }
}
