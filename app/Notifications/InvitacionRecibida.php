<?php

namespace App\Notifications;

use App\Enums\Rol;
use App\Jobs\Concerns\ConTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Correo con el enlace de activación de una invitación (FR-006, R-04, Regla 5).
 *
 * El token en claro existe solo aquí, para el enlace del correo: en la BD se guarda su
 * SHA-256. La carga de la cola va cifrada (ShouldBeEncrypted) y el parámetro se marca
 * como sensible para que no aparezca en trazas de excepciones ni en los logs.
 * Se encola después del commit (ShouldQueueAfterCommit, que es lo que aplica Laravel a
 * las notificaciones; ShouldDispatchAfterCommit declara la Regla 5).
 */
class InvitacionRecibida extends Notification implements ShouldBeEncrypted, ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    public function __construct(
        int $tenantId,
        #[SensitiveParameter] public readonly string $token,
        public readonly string $municipalidad,
        public readonly Rol $rol,
        public readonly int $diasDeVigencia,
    ) {
        $this->tenantId = $tenantId;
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
            ->subject("Invitación a MuniCAS: {$this->municipalidad}")
            ->greeting('Hola:')
            ->line("La {$this->municipalidad} envía una invitación a MuniCAS con el rol de {$this->rol->etiqueta()}.")
            ->line('Para activar la cuenta, basta con abrir el enlace y definir una contraseña.')
            ->action('Activar cuenta', route('invitaciones.show', ['token' => $this->token]))
            ->line("El enlace es personal, sirve una sola vez y vence en {$this->diasDeVigencia} días.")
            ->line('Si esta invitación no se esperaba, este correo se puede ignorar.');
    }
}
