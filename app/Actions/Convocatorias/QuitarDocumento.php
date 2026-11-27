<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoDocumento;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Services\AlmacenDeDocumentos;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quita un documento (FR-004, FR-015, R-67): uno pendiente o rechazado en cualquier momento; uno
 * verificado solo en borrador, porque ningún documento verificado de una convocatoria que salió
 * de borrador se borra (se reemplaza con fe de erratas). El objeto se borra después del commit.
 */
class QuitarDocumento
{
    public const string VERIFICADO_PUBLICADO = 'Un documento verificado de una convocatoria publicada no se quita: se reemplaza con una fe de erratas.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly AlmacenDeDocumentos $almacen,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, DocumentoConvocatoria $documento): void
    {
        DB::transaction(function () use ($convocatoria, $documento): void {
            if ($documento->estado === EstadoDocumento::Verificado) {
                $reservada = Convocatoria::query()
                    ->whereKey($convocatoria->id)
                    ->where('estado', EstadoConvocatoria::Borrador)
                    ->increment('version');

                if ($reservada === 0) {
                    throw ValidationException::withMessages(['documento' => self::VERIFICADO_PUBLICADO]);
                }
            }

            DocumentoConvocatoria::query()->whereKey($documento->id)->where('convocatoria_id', $convocatoria->id)->delete();

            $this->auditor->registrar('documento.quitado', $convocatoria, [
                'documento_id' => $documento->id,
                'tipo' => $documento->tipo->value,
            ]);

            DB::afterCommit(fn () => $this->almacen->borrar($documento->clave));
        });
    }
}
