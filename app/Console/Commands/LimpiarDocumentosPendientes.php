<?php

namespace App\Console\Commands;

use App\Enums\EstadoDocumento;
use App\Models\DocumentoConvocatoria;
use App\Services\AlmacenDeDocumentos;
use App\Services\MunicipalidadActual;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Borra los documentos que se quedaron `pendiente` más de `documentos_pendientes_horas` (la
 * subida nunca se confirmó), con su objeto en el almacenamiento (R-67). Compara con la hora de
 * la BD. Corre en un contexto global declarado y es repetible: una segunda corrida no encuentra
 * filas. Si un objeto no se puede borrar, la fila se conserva para la siguiente corrida.
 */
#[Signature('municas:limpiar-documentos-pendientes')]
#[Description('Borra los documentos de convocatorias cuya subida no se confirmó en 24 horas')]
class LimpiarDocumentosPendientes extends Command
{
    public function handle(RelojDeBaseDeDatos $reloj, AlmacenDeDocumentos $almacen, MunicipalidadActual $municipalidadActual): int
    {
        $horas = (int) config('municas.documentos_pendientes_horas');

        $borrados = $municipalidadActual->sinAislamiento(function () use ($reloj, $almacen, $horas): int {
            $borrados = 0;

            DocumentoConvocatoria::query()
                ->where('estado', EstadoDocumento::Pendiente)
                ->where('created_at', '<', $reloj->ahora()->subHours($horas))
                ->chunkById(100, function (Collection $documentos) use ($almacen, &$borrados): void {
                    foreach ($documentos as $documento) {
                        try {
                            $almacen->borrar($documento->clave);
                        } catch (Throwable $error) {
                            report($error);

                            continue;
                        }

                        $borrados += DocumentoConvocatoria::query()
                            ->whereKey($documento->id)
                            ->where('estado', EstadoDocumento::Pendiente)
                            ->delete();
                    }
                });

            return $borrados;
        });

        $this->info($borrados === 1 ? 'Se borró 1 documento pendiente.' : "Se borraron {$borrados} documentos pendientes.");

        return self::SUCCESS;
    }
}
