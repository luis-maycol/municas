<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use Carbon\CarbonImmutable;
use Database\Factories\ResultadoPublicadoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Resultado de una postulación en una publicación (FR-026, FR-027), inmutable y sin
 * `updated_at`. `publico` es lo que ve cualquiera; `detalle`, solo el postulante, y la
 * retención lo vacía junto con `nombres` (R-114), que es la única escritura posterior y la
 * hace `municas:suprimir-postulaciones` con una sentencia propia.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $publicacion_id
 * @property int $postulacion_id
 * @property int $puesto_id
 * @property int $posicion
 * @property string $codigo
 * @property string|null $nombres
 * @property string $dni_parcial
 * @property string $resultado
 * @property int|null $orden_merito
 * @property array<string, mixed> $publico
 * @property array<string, mixed>|null $detalle
 * @property bool $puede_reclamar
 * @property CarbonImmutable|null $created_at
 * @property-read Municipalidad $municipalidad
 * @property-read Publicacion $publicacion
 * @property-read Postulacion $postulacion
 * @property-read Puesto $puesto
 */
#[Table('resultados_publicados')]
#[Fillable([])]
class ResultadoPublicado extends Model
{
    /** @use HasFactory<ResultadoPublicadoFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Un resultado publicado es inmutable.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'posicion' => 'integer',
            'orden_merito' => 'integer',
            'publico' => 'array',
            'detalle' => 'array',
            'puede_reclamar' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Publicacion, $this>
     */
    public function publicacion(): BelongsTo
    {
        return $this->belongsTo(Publicacion::class);
    }

    /**
     * @return BelongsTo<Postulacion, $this>
     */
    public function postulacion(): BelongsTo
    {
        return $this->belongsTo(Postulacion::class);
    }

    /**
     * @return BelongsTo<Puesto, $this>
     */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }
}
