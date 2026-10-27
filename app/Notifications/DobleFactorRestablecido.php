<?php

namespace App\Notifications;

use App\Jobs\Concerns\ConTenant;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso de que un rol superior restableció el doble factor del usuario: sus sesiones y códigos
 * anteriores ya no valen y deberá configurar un factor nuevo (FR-014b, R-05). Lleva el
 * `tenantId` del afectado; si es un Súper Admin, no tiene municipalidad y declara el contexto
 * global (FR-015a, Regla 5).
 */
class DobleFactorRestablecido extends Notification implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    public function __construct(User $afectado)
    {
        if ($afectado->esSuperAdmin()) {
            $this->contextoGlobal = true;
        } else {
            $this->tenantId = $afectado->tenant_id;
        }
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
            ->subject('Se restableció el doble factor de la cuenta en MuniCAS')
            ->greeting('Hola:')
            ->line('Un administrador restableció el doble factor de autenticación de la cuenta.')
            ->line('Por seguridad, se cerraron las sesiones abiertas y los códigos de recuperación anteriores ya no sirven.')
            ->line('Al volver a iniciar sesión será necesario configurar un nuevo doble factor en la aplicación de autenticación.')
            ->action('Iniciar sesión', route('login'))
            ->line('Si este restablecimiento no se pidió, es importante avisar de inmediato al administrador que gestiona la cuenta.');
    }
}
