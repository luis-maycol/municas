<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Enums\TipoComunicado;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Publica un comunicado o una fe de erratas de texto (FR-025, FR-026) en una convocatoria que
 * no es borrador, en cualquier estado posterior. La primera sentencia es el `UPDATE`
 * condicional de R-66 (sube `version` solo si la convocatoria ya salió de borrador en la BD).
 * El comunicado es inmutable; la auditoría guarda su id y su tipo, no el texto. Borra la caché
 * del portal después del commit.
 */
class PublicarComunicado
{
    public const string EN_BORRADOR = 'Un borrador no tiene comunicados: se publican después de publicar la convocatoria.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, TipoComunicado $tipo, string $titulo, string $texto, ?DocumentoConvocatoria $adjunto = null): Comunicado
    {
        if ($tipo->esDelSistema()) {
            throw new LogicException("Los comunicados de tipo «{$tipo->etiqueta()}» solo los publica el sistema (FR-026).");
        }

        return DB::transaction(function () use ($convocatoria, $tipo, $titulo, $texto, $adjunto): Comunicado {
            $reservada = Convocatoria::query()
                ->whereKey($convocatoria->id)
                ->where('estado', '<>', EstadoConvocatoria::Borrador)
                ->increment('version');

            if ($reservada === 0) {
                throw ValidationException::withMessages(['version' => self::EN_BORRADOR]);
            }

            $comunicado = $convocatoria->comunicados()->create([
                'tipo' => $tipo,
                'titulo' => trim($titulo),
                'texto' => trim($texto),
                'documento_id' => $adjunto?->id,
                'publicado_por' => auth()->id(),
                'publicado_en' => $this->reloj->ahora(),
            ]);

            $this->auditor->registrar('comunicado.publicado', $convocatoria, [
                'comunicado_id' => $comunicado->id,
                'tipo' => $tipo->value,
                'documento_id' => $adjunto?->id,
            ]);

            $this->catalogo->invalidarConvocatoria($convocatoria, siempre: true);

            return $comunicado;
        });
    }
}
