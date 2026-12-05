<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\TipoAceptacion;
use Carbon\CarbonImmutable;
use Database\Factories\AceptacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Aceptación de una declaración jurada, un formato de la convocatoria o el consentimiento de
 * datos, registrada al enviar una versión (FR-019 a FR-021, R-89). Guarda la huella de lo
 * aceptado, la hora del envío y la IP. Es inmutable: el modelo rechaza actualizarla y borrarla.
 * `referencia_id` es una columna generada (texto legal o documento) que nunca se escribe.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $version_postulacion_id
 * @property int $postulante_id
 * @property TipoAceptacion $tipo
 * @property int|null $texto_legal_id
 * @property int|null $documento_convocatoria_id
 * @property string $sha256_contenido
 * @property-read int $referencia_id
 * @property CarbonImmutable $aceptada_en
 * @property string $ip
 * @property-read Municipalidad $municipalidad
 * @property-read VersionPostulacion $version
 * @property-read Postulante $postulante
 * @property-read TextoLegal|null $textoLegal
 * @property-read DocumentoConvocatoria|null $documentoConvocatoria
 */
#[Table('aceptaciones')]
#[Fillable(['version_postulacion_id', 'postulante_id', 'tipo', 'texto_legal_id', 'documento_convocatoria_id', 'sha256_contenido', 'aceptada_en', 'ip'])]
class Aceptacion extends Model
{
    /** @use HasFactory<AceptacionFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Una aceptación es inmutable: no se puede cambiar.');
        });

        static::deleting(function (): never {
            throw new LogicException('Una aceptación es inmutable: no se puede borrar.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoAceptacion::class,
            'referencia_id' => 'integer',
            'aceptada_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<VersionPostulacion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(VersionPostulacion::class, 'version_postulacion_id');
    }

    /**
     * @return BelongsTo<Postulante, $this>
     */
    public function postulante(): BelongsTo
    {
        return $this->belongsTo(Postulante::class);
    }

    /**
     * @return BelongsTo<TextoLegal, $this>
     */
    public function textoLegal(): BelongsTo
    {
        return $this->belongsTo(TextoLegal::class);
    }

    /**
     * @return BelongsTo<DocumentoConvocatoria, $this>
     */
    public function documentoConvocatoria(): BelongsTo
    {
        return $this->belongsTo(DocumentoConvocatoria::class);
    }
}
