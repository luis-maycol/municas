<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use Carbon\CarbonImmutable;
use Database\Factories\VersionPostulacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Versión enviada de una postulación, inmutable (FR-008, R-84 a R-86). La inserta
 * `ConfirmarPostulacion` con el `INSERT ... SELECT` de R-84; nada es asignable en masa. Solo
 * `sello`, `constancia_clave`, `constancia_generada_en` y `constancia_bytes` pasan una vez de
 * nulo a valor: el modelo rechaza cualquier otro cambio, y los `UPDATE` de esas columnas llevan
 * `whereNull`. Sin `updated_at`. La única excepción es la supresión por plazo de retención de
 * `municas:suprimir-postulaciones` (FR-040, R-98).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $postulacion_id
 * @property int $numero
 * @property int $revision
 * @property int $puesto_id
 * @property CarbonImmutable $enviada_en
 * @property array<string, mixed> $contenido
 * @property string $huella_expediente
 * @property string|null $sello
 * @property string $ip
 * @property bool $bonificacion_discapacidad
 * @property bool $bonificacion_ffaa
 * @property string|null $constancia_clave
 * @property CarbonImmutable|null $constancia_generada_en
 * @property int|null $constancia_bytes
 * @property CarbonImmutable|null $created_at
 * @property-read Municipalidad $municipalidad
 * @property-read Postulacion $postulacion
 * @property-read Puesto $puesto
 * @property-read Collection<int, Sustento> $sustentos
 * @property-read Collection<int, Aceptacion> $aceptaciones
 */
#[Table('versiones_postulacion')]
#[Fillable([])]
class VersionPostulacion extends Model
{
    /** @use HasFactory<VersionPostulacionFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    public const UPDATED_AT = null;

    /**
     * Columnas que pasan una sola vez de nulo a valor.
     *
     * @var list<string>
     */
    public const array COMPLETABLES = ['sello', 'constancia_clave', 'constancia_generada_en', 'constancia_bytes'];

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            foreach (array_keys($version->getDirty()) as $columna) {
                if (! in_array($columna, self::COMPLETABLES, true) || $version->getOriginal($columna) !== null) {
                    throw new LogicException("Una versión enviada es inmutable: no se puede cambiar {$columna}.");
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'revision' => 'integer',
            'enviada_en' => 'immutable_datetime',
            'contenido' => 'array',
            'bonificacion_discapacidad' => 'boolean',
            'bonificacion_ffaa' => 'boolean',
            'constancia_generada_en' => 'immutable_datetime',
            'constancia_bytes' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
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

    /**
     * Sustentos que forman esta versión (`version_sustento`).
     *
     * @return BelongsToMany<Sustento, $this>
     */
    public function sustentos(): BelongsToMany
    {
        return $this->belongsToMany(Sustento::class, 'version_sustento', 'version_postulacion_id', 'sustento_id');
    }

    /**
     * @return HasMany<Aceptacion, $this>
     */
    public function aceptaciones(): HasMany
    {
        return $this->hasMany(Aceptacion::class);
    }
}
