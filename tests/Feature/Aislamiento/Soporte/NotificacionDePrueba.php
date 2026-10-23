<?php

namespace Tests\Feature\Aislamiento\Soporte;

use App\Jobs\Concerns\ConTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Notificación de prueba (ColasYConsolaTest): su canal marca las invitaciones que ve.
 */
class NotificacionDePrueba extends Notification implements ShouldDispatchAfterCommit, ShouldQueue
{
    use ConTenant, Queueable;

    public function __construct(?int $tenantId, bool $contextoGlobal = false)
    {
        $this->tenantId = $tenantId;
        $this->contextoGlobal = $contextoGlobal;
    }

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [CanalDePrueba::class];
    }
}
