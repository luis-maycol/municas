<?php

namespace App\Jobs;

use App\Jobs\Concerns\ConTenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Genera una sola vez el PDF de la constancia de una versión enviada (FR-024, FR-026, R-88), en
 * la cola `cola_constancias` y después del commit del envío: el postulante no espera el PDF para
 * tener su código (FR-037). Solo lleva IDs (R-93). `handle()` lo completa T400.
 */
class GenerarConstancia implements ShouldBeUnique, ShouldDispatchAfterCommit, ShouldQueue
{
    use ConTenant, Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** Un redespacho mientras hay uno en cola no se agrega (segundos). */
    public int $uniqueFor = 600;

    public function __construct(int $tenantId, public readonly int $versionId)
    {
        $this->tenantId = $tenantId;
        $this->onQueue((string) config('municas.cola_constancias'));
    }

    public function uniqueId(): string
    {
        return (string) $this->versionId;
    }

    /**
     * Espera creciente entre intentos (segundos).
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(): void
    {
        //
    }
}
