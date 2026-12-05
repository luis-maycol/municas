<?php

namespace App\Jobs;

use App\Jobs\Concerns\ConTenant;
use App\Models\VersionPostulacion;
use App\Services\AlmacenDeDocumentos;
use App\Services\GeneradorDeConstancia;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Genera una sola vez el PDF de la constancia de una versión enviada (FR-024, FR-026, R-88), en
 * la cola `cola_constancias` y después del commit del envío: el postulante no espera el PDF para
 * tener su código (FR-037). Solo lleva IDs (R-93).
 *
 * Idempotente: si la versión ya tiene constancia, no hace nada; es única por versión (un
 * redespacho mientras hay uno en cola no se agrega) y, si otro proceso llenó la clave mientras
 * generaba (el `UPDATE ... whereNull` afecta 0 filas), borra el PDF que acaba de guardar. Nunca
 * reemplaza una constancia: es la foto inmutable de su versión (FR-026).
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

    public function handle(GeneradorDeConstancia $generador, AlmacenDeDocumentos $almacen, RelojDeBaseDeDatos $reloj): void
    {
        $version = VersionPostulacion::query()->useWritePdo()->with('postulacion.convocatoria')->find($this->versionId);

        if ($version === null || $version->constancia_clave !== null || $version->sello === null) {
            return;
        }

        $pdf = $generador->pdf($version);
        $clave = $almacen->claveNueva($version->postulacion->convocatoria);
        $almacen->guardar($clave, $pdf);

        $guardada = VersionPostulacion::query()
            ->whereKey($version->id)
            ->whereNull('constancia_clave')
            ->update([
                'constancia_clave' => $clave,
                'constancia_generada_en' => $reloj->expresionAhora(),
                'constancia_bytes' => strlen($pdf),
            ]);

        if ($guardada === 0) {
            $almacen->borrar($clave);
        }
    }
}
