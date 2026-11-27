<?php

namespace App\Jobs;

use App\Enums\EstadoDocumento;
use App\Enums\TipoDocumento;
use App\Jobs\Concerns\ConTenant;
use App\Models\DocumentoConvocatoria;
use App\Services\AlmacenDeDocumentos;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Verifica un documento subido directo al almacenamiento (FR-015, R-67, Regla 4): tamaño real
 * de hasta `documento_max_bytes`, primeros bytes `%PDF-` y SHA-256 leyendo el objeto por partes.
 * Lo marca `verificado` o `rechazado` con su motivo (y borra el objeto rechazado). Si reemplaza a
 * otro documento, o son bases nuevas, marca el anterior `reemplazado_en` en la misma
 * transacción; el anterior se conserva (R-67). Un documento que ya no está `pendiente` (job
 * repetido) no se toca. Corre en la municipalidad del documento (`tenantId` explícito). Si la
 * convocatoria no es borrador, borra la caché del portal después del commit (FR-034).
 */
class VerificarDocumento implements ShouldDispatchAfterCommit, ShouldQueue
{
    use ConTenant, Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** Bytes que se leen por vez al calcular la huella. */
    private const int BLOQUE = 1048576;

    public function __construct(int $tenantId, public readonly int $documentoId, public readonly ?int $reemplazaId = null)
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
        return [10, 60];
    }

    public function handle(AlmacenDeDocumentos $almacen, RelojDeBaseDeDatos $reloj, Auditor $auditor, CatalogoDeConvocatorias $catalogo): void
    {
        $documento = DocumentoConvocatoria::query()->useWritePdo()->find($this->documentoId);

        if ($documento === null || $documento->estado !== EstadoDocumento::Pendiente) {
            return;
        }

        $tamano = $almacen->tamano($documento->clave);
        $maximo = (int) config('municas.documento_max_bytes');

        if ($tamano === null) {
            $this->rechazar($documento, 'El archivo no llegó al almacenamiento. Hay que subirlo otra vez.', $almacen, $auditor);

            return;
        }

        if ($tamano > $maximo) {
            $megas = intdiv($maximo, 1048576);
            $this->rechazar($documento, "El archivo supera el tamaño máximo de {$megas} MB.", $almacen, $auditor);

            return;
        }

        $huella = $this->huella($almacen, $documento->clave);

        if ($huella === null || ! str_starts_with($huella['cabecera'], '%PDF-')) {
            $this->rechazar($documento, 'El archivo no es un PDF.', $almacen, $auditor);

            return;
        }

        DB::transaction(function () use ($documento, $tamano, $huella, $reloj, $auditor, $catalogo): void {
            $this->marcarReemplazados($documento, $reloj);

            $verificado = DocumentoConvocatoria::query()
                ->whereKey($documento->id)
                ->where('estado', EstadoDocumento::Pendiente)
                ->update([
                    'estado' => EstadoDocumento::Verificado,
                    'tamano_bytes' => $tamano,
                    'sha256' => $huella['sha256'],
                    'verificado_en' => $reloj->expresionAhora(),
                ]);

            if ($verificado === 1) {
                $auditor->registrar('documento.verificado', $documento->convocatoria, [
                    'documento_id' => $documento->id,
                    'tipo' => $documento->tipo->value,
                    'tamano_bytes' => $tamano,
                ], $this->tenantId, sinActor: true);

                $catalogo->invalidarConvocatoria($documento->convocatoria);
            }
        });
    }

    /**
     * Las bases nuevas reemplazan a las vigentes (una sola por convocatoria, `UNIQUE`); otro
     * tipo reemplaza solo al documento indicado al confirmar.
     */
    private function marcarReemplazados(DocumentoConvocatoria $documento, RelojDeBaseDeDatos $reloj): void
    {
        $esBases = $documento->tipo === TipoDocumento::Bases;

        if (! $esBases && $this->reemplazaId === null) {
            return;
        }

        $anteriores = DocumentoConvocatoria::query()
            ->where('convocatoria_id', $documento->convocatoria_id)
            ->whereKeyNot($documento->id)
            ->where('estado', EstadoDocumento::Verificado)
            ->whereNull('reemplazado_en')
            ->get(['id', 'tipo'])
            ->filter(fn (DocumentoConvocatoria $anterior): bool => ($esBases && $anterior->tipo === TipoDocumento::Bases) || $anterior->id === $this->reemplazaId)
            ->modelKeys();

        if ($anteriores !== []) {
            DocumentoConvocatoria::query()->whereKey($anteriores)->update(['reemplazado_en' => $reloj->expresionAhora()]);
        }
    }

    private function rechazar(DocumentoConvocatoria $documento, string $motivo, AlmacenDeDocumentos $almacen, Auditor $auditor): void
    {
        $rechazado = DocumentoConvocatoria::query()
            ->whereKey($documento->id)
            ->where('estado', EstadoDocumento::Pendiente)
            ->update(['estado' => EstadoDocumento::Rechazado, 'motivo_rechazo' => $motivo]);

        if ($rechazado === 0) {
            return;
        }

        $almacen->borrar($documento->clave);

        $auditor->registrar('documento.rechazado', $documento->convocatoria, [
            'documento_id' => $documento->id,
            'tipo' => $documento->tipo->value,
            'motivo' => $motivo,
        ], $this->tenantId, sinActor: true);
    }

    /**
     * Primeros bytes y SHA-256 del objeto, leyéndolo por partes sin cargarlo en memoria.
     *
     * @return array{cabecera: string, sha256: string}|null
     */
    private function huella(AlmacenDeDocumentos $almacen, string $clave): ?array
    {
        $flujo = $almacen->abrir($clave);

        if ($flujo === null) {
            return null;
        }

        try {
            $contexto = hash_init('sha256');
            $cabecera = '';

            while (! feof($flujo)) {
                $bloque = fread($flujo, self::BLOQUE);

                if ($bloque === false) {
                    return null;
                }

                if (strlen($cabecera) < 5) {
                    $cabecera .= substr($bloque, 0, 5 - strlen($cabecera));
                }

                hash_update($contexto, $bloque);
            }

            return ['cabecera' => $cabecera, 'sha256' => hash_final($contexto)];
        } finally {
            fclose($flujo);
        }
    }
}
