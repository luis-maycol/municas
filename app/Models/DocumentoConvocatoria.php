<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoDocumento;
use App\Enums\TipoDocumento;
use Carbon\CarbonImmutable;
use Database\Factories\DocumentoConvocatoriaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Metadatos de un PDF de la convocatoria (FR-015, R-67, Regla 4): la clave del objeto en el
 * disco `archivos`, su tamaño real y su SHA-256 tras verificarlo. El archivo nunca pasa por PHP
 * al subirse ni se guarda en MySQL. `estado`, `tamano_bytes`, `sha256` y las fechas solo los
 * escriben la acción de subida y `VerificarDocumento`.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property TipoDocumento $tipo
 * @property string $nombre
 * @property string $clave
 * @property int|null $tamano_bytes
 * @property string|null $sha256
 * @property EstadoDocumento $estado
 * @property string|null $motivo_rechazo
 * @property int $subido_por
 * @property CarbonImmutable|null $verificado_en
 * @property CarbonImmutable|null $reemplazado_en
 * @property-read int|null $bases_vigentes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 */
#[Table('documentos_convocatoria')]
#[Fillable(['tipo', 'nombre'])]
class DocumentoConvocatoria extends Model
{
    /** @use HasFactory<DocumentoConvocatoriaFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoDocumento::class,
            'estado' => EstadoDocumento::class,
            'tamano_bytes' => 'integer',
            'verificado_en' => 'immutable_datetime',
            'reemplazado_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Convocatoria, $this>
     */
    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }

    public function estaVigente(): bool
    {
        return $this->estado === EstadoDocumento::Verificado && $this->reemplazado_en === null;
    }
}
