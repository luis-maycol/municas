<?php

namespace App\Jobs;

use App\Enums\EstadoPostulacion;
use App\Jobs\Concerns\ConTenant;
use App\Models\Postulacion;
use App\Notifications\ConvocatoriaConcluida;
use App\Services\CuentasDePostulantes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Reparte el aviso de convocatoria concluida (FR-005, R-120) a cada postulación enviada, en lotes
 * de 200, después del commit de la conclusión o de la declaración de desierta. Las retiradas no
 * reciben. Repetirlo no duplica avisos (R-119). `ShouldQueueAfterCommit` lo difiere hasta el
 * commit; la cola no mira `ShouldDispatchAfterCommit` (R-130).
 */
class AvisarConvocatoriaConcluida implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Dispatchable, InteractsWithQueue, Queueable;

    private const int LOTE = 200;

    public function __construct(int $tenantId, public readonly int $convocatoriaId)
    {
        $this->tenantId = $tenantId;
    }

    public function handle(CuentasDePostulantes $cuentas): void
    {
        Postulacion::query()
            ->useWritePdo()
            ->where('convocatoria_id', $this->convocatoriaId)
            ->where('estado', EstadoPostulacion::Enviada)
            ->select(['id', 'tenant_id', 'postulante_id'])
            ->chunkById(self::LOTE, function (Collection $postulaciones) use ($cuentas): void {
                foreach ($cuentas->dePostulaciones($postulaciones) as $postulacionId => $cuenta) {
                    $cuenta->notify(new ConvocatoriaConcluida((int) $this->tenantId, $postulacionId, $this->convocatoriaId));
                }
            });
    }
}
