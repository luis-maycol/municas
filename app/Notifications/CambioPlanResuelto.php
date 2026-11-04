<?php

namespace App\Notifications;

use App\Enums\PeriodoContratado;
use App\Jobs\Concerns\ConTenant;
use App\Services\FormatoDeSoles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo a cada RRHH activo con el resultado de la solicitud de cambio de plan (FR-030, R-25).
 * Se encola después del commit (ShouldQueueAfterCommit; ShouldDispatchAfterCommit declara la
 * Regla 5): una falla de envío se reintenta en la cola y nunca revierte la resolución. Lleva el
 * `tenantId` de la municipalidad (FR-032). Trato neutro, como el resto del panel.
 */
class CambioPlanResuelto extends Notification implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Queueable;

    /**
     * Si se aprobó: plan, periodo y precio aplicado. Si se rechazó: la observación.
     */
    public function __construct(
        int $tenantId,
        public readonly string $municipalidad,
        public readonly string $slug,
        public readonly bool $aprobada,
        public readonly string $plan,
        public readonly PeriodoContratado $periodo,
        public readonly ?int $precioAplicadoCentimos,
        public readonly ?string $observacion,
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
        $correo = (new MailMessage)->greeting('Hola:');

        if ($this->aprobada) {
            $correo->subject('Cambio de plan aprobado')
                ->line("Se aprobó la solicitud de cambio de plan de la {$this->municipalidad}.")
                ->line("Plan: {$this->plan}. Periodo: {$this->periodo->etiqueta()}. Precio: ".FormatoDeSoles::formatear((int) $this->precioAplicadoCentimos).' (incluye IGV).')
                ->line('Los límites del nuevo plan ya están vigentes.');
        } else {
            $correo->subject('Cambio de plan rechazado')
                ->line("Se rechazó la solicitud de cambio a {$this->plan} ({$this->periodo->etiqueta()}) de la {$this->municipalidad}.")
                ->line("Observación del Súper Admin: {$this->observacion}")
                ->line('El plan contratado no cambió. Se puede enviar una nueva solicitud desde «Mi plan».');
        }

        return $correo->action('Ver Mi plan', route('rrhh.plan.show', ['municipalidad' => $this->slug]));
    }
}
