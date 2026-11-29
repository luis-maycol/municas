<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Enums\TipoComunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancela una convocatoria publicada, en postulación, cerrada o en evaluación (FR-027, R-66).
 * La primera sentencia es el `UPDATE` condicional con la versión leída y el estado permitido,
 * que fija `cancelada_en` con la hora de la BD. En la misma transacción publica el comunicado
 * de tipo `cancelacion` con el motivo y el sustento, y audita el estado anterior y el nuevo
 * (sin el motivo, que es texto libre). Desde entonces no cuenta para el límite del plan y el
 * portal la muestra «Cancelada» en la siguiente carga.
 */
class CancelarConvocatoria
{
    public const string EN_BORRADOR = 'Un borrador no se cancela: si ya no sirve, se elimina.';

    /** Estados desde los que se puede cancelar (FR-017). */
    private const array CANCELABLES = [
        EstadoConvocatoria::Publicada,
        EstadoConvocatoria::EnPostulacion,
        EstadoConvocatoria::Cerrada,
        EstadoConvocatoria::EnEvaluacion,
    ];

    public function __construct(
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, string $motivo, DocumentoConvocatoria $sustento, int $version): void
    {
        DB::transaction(function () use ($convocatoria, $motivo, $sustento, $version): void {
            $estadoAnterior = $convocatoria->estado;

            $canceladas = Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('version', $version)
                ->whereIn('estado', self::CANCELABLES)
                ->increment('version', 1, [
                    'estado' => EstadoConvocatoria::Cancelada,
                    'cancelada_en' => $this->reloj->expresionAhora(),
                ]);

            if ($canceladas === 0) {
                throw $this->rechazo($convocatoria, $version);
            }

            $comunicado = $convocatoria->comunicados()->create([
                'tipo' => TipoComunicado::Cancelacion,
                'titulo' => 'Cancelación de la convocatoria',
                'texto' => "Se cancela la convocatoria {$convocatoria->codigo}. Motivo: {$motivo}",
                'documento_id' => $sustento->id,
                'publicado_por' => auth()->id(),
                'publicado_en' => $this->reloj->ahora(),
            ]);

            $this->auditor->registrar('convocatoria.cancelada', $convocatoria, [
                'estado_anterior' => $estadoAnterior->value,
                'estado_nuevo' => EstadoConvocatoria::Cancelada->value,
                'documento_id' => $sustento->id,
                'comunicado_id' => $comunicado->id,
            ]);

            $this->catalogo->invalidarConvocatoria($convocatoria, siempre: true);
        });
    }

    private function rechazo(Convocatoria $convocatoria, int $version): ValidationException
    {
        $actual = Convocatoria::query()->useWritePdo()->whereKey($convocatoria->id)->first();

        return ValidationException::withMessages(['version' => match (true) {
            $actual === null || $actual->version !== $version => GuardaDeConvocatoria::CAMBIO_CONCURRENTE,
            $actual->estado === EstadoConvocatoria::Borrador => self::EN_BORRADOR,
            default => GuardaDeConvocatoria::NO_EDITABLE,
        }]);
    }
}
