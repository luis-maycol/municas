<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\EtapaDeResultados;
use Carbon\CarbonImmutable;
use Database\Factories\PublicacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Publicación de los resultados de una etapa (R-106), inmutable y sin `updated_at`. `numero` 1 es
 * la original; las siguientes son nuevas publicaciones tras reclamos fundados (FR-032).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property EtapaDeResultados $etapa
 * @property int $numero
 * @property int $acta_id
 * @property int $publicada_por
 * @property CarbonImmutable $publicada_en
 * @property CarbonImmutable|null $reclamos_inicio_en
 * @property CarbonImmutable|null $reclamos_fin_en
 * @property CarbonImmutable|null $created_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read Acta $acta
 * @property-read User $publicadaPor
 * @property-read Collection<int, ResultadoPublicado> $resultados
 * @property-read Collection<int, Reclamo> $reclamos
 */
#[Table('publicaciones')]
#[Fillable([])]
class Publicacion extends Model
{
    /** @use HasFactory<PublicacionFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Una publicación es inmutable.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'etapa' => EtapaDeResultados::class,
            'numero' => 'integer',
            'publicada_en' => 'immutable_datetime',
            'reclamos_inicio_en' => 'immutable_datetime',
            'reclamos_fin_en' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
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
     * @return BelongsTo<Acta, $this>
     */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publicadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publicada_por');
    }

    /**
     * @return HasMany<ResultadoPublicado, $this>
     */
    public function resultados(): HasMany
    {
        return $this->hasMany(ResultadoPublicado::class);
    }

    /**
     * @return HasMany<Reclamo, $this>
     */
    public function reclamos(): HasMany
    {
        return $this->hasMany(Reclamo::class);
    }
}
