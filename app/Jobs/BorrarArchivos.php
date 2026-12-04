<?php

namespace App\Jobs;

use App\Jobs\Concerns\ConTenant;
use App\Services\AlmacenDeDocumentos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Borra del almacenamiento los archivos de filas que ya se eliminaron (FR-039, R-98), después del
 * commit. Borrar un objeto que ya no está no es un error, así que se puede reintentar.
 */
class BorrarArchivos implements ShouldDispatchAfterCommit, ShouldQueue
{
    use ConTenant, Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /**
     * @param  list<string>  $claves
     */
    public function __construct(int $tenantId, public readonly array $claves)
    {
        $this->tenantId = $tenantId;
    }

    /**
     * Espera creciente entre intentos (segundos).
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(AlmacenDeDocumentos $almacen): void
    {
        foreach ($this->claves as $clave) {
            $almacen->borrar($clave);
        }
    }
}
