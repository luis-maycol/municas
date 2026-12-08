<?php

namespace App\Jobs;

use App\Jobs\Concerns\ConTenant;
use App\Models\Acta;
use App\Services\AlmacenDeDocumentos;
use App\Services\Auditor;
use App\Services\GeneradorDeActa;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Genera una sola vez el PDF de un acta (FR-020, R-104) en la cola de constancias y después del
 * commit de la acción que la creó: RRHH no espera el PDF dentro de la petición. Solo lleva IDs.
 *
 * Idempotente: si el acta ya tiene PDF no hace nada; es única por acta (un redespacho mientras
 * hay uno en cola no se agrega) y, si otro proceso llenó la clave mientras generaba (el
 * `UPDATE ... whereNull` afecta 0 filas), borra el PDF que acaba de guardar. Nunca reemplaza un
 * PDF: el acta es la foto inmutable de sus resultados.
 */
class GenerarActa implements ShouldBeUnique, ShouldDispatchAfterCommit, ShouldQueue
{
    use ConTenant, Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** Un redespacho mientras hay uno en cola no se agrega (segundos). */
    public int $uniqueFor = 600;

    public function __construct(int $tenantId, public readonly int $actaId)
    {
        $this->tenantId = $tenantId;
        $this->onQueue((string) config('municas.cola_constancias'));
    }

    public function uniqueId(): string
    {
        return (string) $this->actaId;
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

    public function handle(GeneradorDeActa $generador, AlmacenDeDocumentos $almacen, RelojDeBaseDeDatos $reloj, Auditor $auditor): void
    {
        $acta = Acta::query()->useWritePdo()->with(['convocatoria', 'municipalidad'])->find($this->actaId);

        if ($acta === null || $acta->pdf_clave !== null) {
            return;
        }

        $pdf = $generador->pdf($acta);
        $clave = $almacen->claveNueva($acta->convocatoria);
        $almacen->guardar($clave, $pdf);

        $guardada = Acta::query()
            ->whereKey($acta->id)
            ->whereNull('pdf_clave')
            ->update([
                'pdf_clave' => $clave,
                'pdf_bytes' => strlen($pdf),
                'pdf_sha256' => hash('sha256', $pdf),
                'pdf_generado_en' => $reloj->expresionAhora(),
            ]);

        if ($guardada === 0) {
            $almacen->borrar($clave);

            return;
        }

        $auditor->registrar('acta.pdf_listo', $acta, [
            'etapa' => $acta->etapa->value,
            'numero' => $acta->numero,
            'bytes' => strlen($pdf),
        ], $this->tenantId, sinActor: true);
    }
}
