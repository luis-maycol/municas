<?php

namespace App\Http\Requests\Rrhh\Concerns;

use App\Enums\EstadoDocumento;
use App\Enums\TipoDocumento;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;

/**
 * Documento verificado y vigente de un tipo, de la convocatoria de la ruta, buscado con el
 * Global Scope: uno de otra convocatoria o municipalidad no existe (FR-038). Lo usan la
 * cancelación (sustento) y los comunicados (adjunto).
 */
trait ConDocumentoDeLaConvocatoria
{
    protected function documentoVerificado(TipoDocumento $tipo, string $campo = 'documento_id'): ?DocumentoConvocatoria
    {
        $convocatoria = $this->route('convocatoria');
        $id = $this->input($campo);

        if (! $convocatoria instanceof Convocatoria || ! is_numeric($id)) {
            return null;
        }

        return DocumentoConvocatoria::query()
            ->whereKey((int) $id)
            ->where('convocatoria_id', $convocatoria->id)
            ->where('tipo', $tipo)
            ->where('estado', EstadoDocumento::Verificado)
            ->whereNull('reemplazado_en')
            ->first();
    }
}
