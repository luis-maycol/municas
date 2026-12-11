<?php

namespace App\Jobs;

use App\Jobs\Concerns\ConTenant;
use App\Models\Publicacion;
use App\Models\ResultadoPublicado;
use App\Notifications\ResultadosPublicados;
use App\Services\CuentasDePostulantes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Reparte el aviso de resultados publicados (FR-002, FR-003, R-120): en la primera publicación,
 * a todas sus filas (también a los «No apto» de los finales, que no pueden reclamar); en una
 * nueva, solo a quienes cambió (`puede_reclamar`). Encola una notificación por persona, en lotes
 * de 200, después del commit de la publicación. Repetirlo no duplica avisos: cada notificación
 * reclama su fila en `avisos_enviados` (R-119).
 *
 * `ShouldQueueAfterCommit` es lo que difiere el job hasta el commit: la cola no mira
 * `ShouldDispatchAfterCommit`, que es el contrato de los eventos (R-130).
 */
class AvisarResultadosPublicados implements ShouldDispatchAfterCommit, ShouldQueueAfterCommit
{
    use ConTenant, Dispatchable, InteractsWithQueue, Queueable;

    private const int LOTE = 200;

    public function __construct(int $tenantId, public readonly int $publicacionId)
    {
        $this->tenantId = $tenantId;
    }

    public function handle(CuentasDePostulantes $cuentas): void
    {
        $publicacion = Publicacion::query()->useWritePdo()->find($this->publicacionId);

        if ($publicacion === null) {
            return;
        }

        ResultadoPublicado::query()
            ->useWritePdo()
            ->where('publicacion_id', $publicacion->id)
            ->when($publicacion->numero > 1, fn ($filas) => $filas->where('puede_reclamar', true))
            ->with('postulacion:id,tenant_id,postulante_id')
            ->chunkById(self::LOTE, function (Collection $filas) use ($cuentas, $publicacion): void {
                foreach ($cuentas->dePostulaciones($filas->pluck('postulacion')) as $postulacionId => $cuenta) {
                    $cuenta->notify(new ResultadosPublicados((int) $this->tenantId, $postulacionId, $publicacion->id));
                }
            });
    }
}
