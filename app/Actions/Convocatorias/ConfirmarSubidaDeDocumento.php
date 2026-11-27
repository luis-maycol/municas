<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoDocumento;
use App\Jobs\VerificarDocumento;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Segundo paso de la subida (FR-015, R-67): el navegador ya hizo el `PUT`; se despacha
 * `VerificarDocumento` después del commit. Las bases y los formatos reservan la convocatoria con
 * la guarda de edición: publicada, el cambio necesita fe de erratas (FR-006). `reemplazaId`
 * indica el documento vigente que el nuevo reemplaza al verificarse.
 */
class ConfirmarSubidaDeDocumento
{
    public const string YA_PROCESADO = 'El documento ya se verificó o se rechazó: hay que recargar la página.';

    public const string REEMPLAZO_INVALIDO = 'El documento a reemplazar debe ser uno vigente del mismo tipo en esta convocatoria.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, DocumentoConvocatoria $documento, ?int $reemplazaId = null, ?string $feDeErratas = null): void
    {
        DB::transaction(function () use ($convocatoria, $documento, $reemplazaId, $feDeErratas): void {
            $comunicado = IniciarSubidaDeDocumento::esDeLaConvocatoria($documento->tipo)
                ? $this->guarda->paraDocumentos($convocatoria, $feDeErratas)
                : null;

            $pendiente = DocumentoConvocatoria::query()->useWritePdo()->whereKey($documento->id)->where('estado', EstadoDocumento::Pendiente)->exists();

            if (! $pendiente) {
                throw ValidationException::withMessages(['documento' => self::YA_PROCESADO]);
            }

            if ($reemplazaId !== null && ! $this->esReemplazable($convocatoria, $documento, $reemplazaId)) {
                throw ValidationException::withMessages(['reemplaza_id' => self::REEMPLAZO_INVALIDO]);
            }

            $this->auditor->registrar('documento.subido', $convocatoria, [
                'documento_id' => $documento->id,
                'tipo' => $documento->tipo->value,
                ...$reemplazaId !== null ? ['reemplaza_id' => $reemplazaId] : [],
                ...$comunicado ? ['fe_de_erratas_id' => $comunicado->id] : [],
            ]);

            VerificarDocumento::dispatch($convocatoria->tenant_id, $documento->id, $reemplazaId);
        });
    }

    private function esReemplazable(Convocatoria $convocatoria, DocumentoConvocatoria $documento, int $reemplazaId): bool
    {
        return DocumentoConvocatoria::query()
            ->useWritePdo()
            ->whereKey($reemplazaId)
            ->where('convocatoria_id', $convocatoria->id)
            ->where('tipo', $documento->tipo)
            ->where('estado', EstadoDocumento::Verificado)
            ->whereNull('reemplazado_en')
            ->exists();
    }
}
