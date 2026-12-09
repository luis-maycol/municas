<?php

namespace App\Actions\Evaluacion;

use App\Actions\Convocatorias\ConfirmarSubidaDeDocumento;
use App\Enums\TipoDocumento;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Services\ResultadosDeEtapa;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Liga el escaneo firmado a su acta (FR-021, R-105): valida que el documento sea de tipo
 * `acta_firmada` de la misma convocatoria y que el acta siga vigente, confirma la subida con la
 * acción de la 004 (que despacha `VerificarDocumento` y audita) y fija `escaneo_documento_id`. Si el
 * acta ya tenía un escaneo verificado, el nuevo lo reemplaza al verificarse; el anterior se
 * conserva con su huella (FR-022).
 */
class ConfirmarEscaneoDeActa
{
    public const string ACTA_NO_VIGENTE = 'El acta ya no coincide con los resultados: genera una nueva.';

    public const string DOCUMENTO_NO_ES_ESCANEO = 'El documento no es un escaneo de acta de esta convocatoria.';

    public function __construct(
        private readonly GuardaDeEvaluacion $guarda,
        private readonly ResultadosDeEtapa $resultados,
        private readonly ConfirmarSubidaDeDocumento $confirmar,
    ) {}

    /**
     * El acta es la vigente de su etapa: la de mayor número y con la huella de los resultados
     * actuales.
     *
     * @throws ValidationException con el motivo en `acta`
     */
    public function comprobarVigente(Convocatoria $convocatoria, Acta $acta): void
    {
        if ($this->resultados->actaVigente($convocatoria, $acta->etapa)?->id !== $acta->id) {
            throw ValidationException::withMessages(['acta' => self::ACTA_NO_VIGENTE]);
        }
    }

    /**
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, Acta $acta, DocumentoConvocatoria $documento): void
    {
        DB::transaction(function () use ($convocatoria, $acta, $documento): void {
            $this->guarda->bloquear($convocatoria);

            if ($documento->tipo !== TipoDocumento::ActaFirmada || $documento->convocatoria_id !== $convocatoria->id) {
                throw ValidationException::withMessages(['documento' => self::DOCUMENTO_NO_ES_ESCANEO]);
            }

            $this->comprobarVigente($convocatoria, $acta);

            $anterior = $acta->escaneo_documento_id === null
                ? null
                : DocumentoConvocatoria::query()->useWritePdo()->find($acta->escaneo_documento_id);

            // Antes de confirmar: la verificación se despacha al terminar y busca el acta por este vínculo.
            Acta::query()->whereKey($acta->id)->update(['escaneo_documento_id' => $documento->id]);

            $this->confirmar->ejecutar($convocatoria, $documento, $anterior?->estaVigente() ? $anterior->id : null);
        });
    }
}
