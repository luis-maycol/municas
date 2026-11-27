<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\TipoComunicado;
use Carbon\CarbonImmutable;
use Database\Factories\ComunicadoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Comunicado o fe de erratas de una convocatoria (FR-025, FR-026, R-73). Inmutable: no hay
 * rutas de edición ni borrado, la Policy los niega y el modelo lanza una excepción si alguien
 * intenta actualizarlo o borrarlo. El texto se muestra como texto plano.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property TipoComunicado $tipo
 * @property string $titulo
 * @property string $texto
 * @property int|null $documento_id
 * @property int $publicado_por
 * @property CarbonImmutable $publicado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read DocumentoConvocatoria|null $documento
 */
#[Table('comunicados')]
#[Fillable(['tipo', 'titulo', 'texto', 'documento_id', 'publicado_por', 'publicado_en'])]
class Comunicado extends Model
{
    /** @use HasFactory<ComunicadoFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    public const string INMUTABLE = 'Un comunicado publicado no se puede editar ni borrar (FR-025).';

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException(self::INMUTABLE));
        static::deleting(fn (): never => throw new LogicException(self::INMUTABLE));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoComunicado::class,
            'publicado_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Convocatoria, $this>
     */
    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }

    /**
     * @return BelongsTo<DocumentoConvocatoria, $this>
     */
    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoConvocatoria::class, 'documento_id');
    }
}
