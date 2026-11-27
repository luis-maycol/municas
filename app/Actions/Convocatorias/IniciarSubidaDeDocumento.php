<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoDocumento;
use App\Enums\TipoDocumento;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\User;
use App\Services\AlmacenDeDocumentos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Primer paso de la subida (FR-015, R-67, Regla 4): crea la fila `pendiente` con su clave y
 * devuelve la URL prefirmada para que el navegador haga el `PUT` directo al almacenamiento. El
 * PDF nunca pasa por PHP. Las bases y los formatos siguen la guarda de edición: borrador, o
 * publicada antes del inicio de la postulación (FR-006a).
 */
class IniciarSubidaDeDocumento
{
    public function __construct(
        private readonly AlmacenDeDocumentos $almacen,
        private readonly GuardaDeConvocatoria $guarda,
    ) {}

    /**
     * @return array{documento: DocumentoConvocatoria, url: string, headers: array<string, string>, vence_en: CarbonImmutable}
     *
     * @throws ValidationException
     */
    public function ejecutar(Convocatoria $convocatoria, TipoDocumento $tipo, string $nombre, int $tamanoBytes, User $actor): array
    {
        return DB::transaction(function () use ($convocatoria, $tipo, $nombre, $tamanoBytes, $actor): array {
            if (self::esDeLaConvocatoria($tipo)) {
                $this->guarda->comprobarDocumentos($convocatoria);
            }

            $documento = new DocumentoConvocatoria(['tipo' => $tipo, 'nombre' => $nombre]);
            $documento->forceFill([
                'convocatoria_id' => $convocatoria->id,
                'clave' => $this->almacen->claveNueva($convocatoria),
                'estado' => EstadoDocumento::Pendiente,
                'subido_por' => $actor->id,
            ])->save();

            return ['documento' => $documento, ...$this->almacen->urlDeSubida($documento->clave, $tamanoBytes)];
        });
    }

    /**
     * Bases y formatos forman parte de la convocatoria y siguen la guarda de edición; los
     * sustentos y adjuntos los valida la acción que los usa (prórroga, cancelación, comunicado).
     */
    public static function esDeLaConvocatoria(TipoDocumento $tipo): bool
    {
        return in_array($tipo, [TipoDocumento::Bases, TipoDocumento::FormatoDeclaracion], true);
    }
}
