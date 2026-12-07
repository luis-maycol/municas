<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\EtapaDeResultados;
use Carbon\CarbonImmutable;
use Database\Factories\ActaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Acta de una etapa con la instantánea congelada de sus resultados (R-103). Es inmutable salvo
 * las columnas del PDF, que pasan una vez de nulo a valor, y el escaneo firmado, que se
 * reemplaza con un documento nuevo (R-105). Sin `updated_at`.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property EtapaDeResultados $etapa
 * @property int $numero
 * @property array<string, mixed> $resultados
 * @property string $huella_resultados
 * @property int $generada_por
 * @property CarbonImmutable $generada_en
 * @property string|null $pdf_clave
 * @property int|null $pdf_bytes
 * @property string|null $pdf_sha256
 * @property CarbonImmutable|null $pdf_generado_en
 * @property int|null $escaneo_documento_id
 * @property CarbonImmutable|null $created_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read User $generadaPor
 * @property-read DocumentoConvocatoria|null $escaneo
 * @property-read Publicacion|null $publicacion
 */
#[Table('actas')]
#[Fillable([])]
class Acta extends Model
{
    /** @use HasFactory<ActaFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    public const UPDATED_AT = null;

    /**
     * Columnas que pasan una sola vez de nulo a valor.
     *
     * @var list<string>
     */
    public const array COMPLETABLES = ['pdf_clave', 'pdf_bytes', 'pdf_sha256', 'pdf_generado_en'];

    protected static function booted(): void
    {
        static::updating(function (self $acta): void {
            foreach (array_keys($acta->getDirty()) as $columna) {
                if ($columna === 'escaneo_documento_id') {
                    continue;
                }

                if (! in_array($columna, self::COMPLETABLES, true) || $acta->getOriginal($columna) !== null) {
                    throw new LogicException("Un acta es inmutable: no se puede cambiar {$columna}.");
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
            'etapa' => EtapaDeResultados::class,
            'numero' => 'integer',
            'resultados' => 'array',
            'generada_en' => 'immutable_datetime',
            'pdf_bytes' => 'integer',
            'pdf_generado_en' => 'immutable_datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function generadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generada_por');
    }

    /**
     * Escaneo firmado vigente (documento de tipo `acta_firmada`).
     *
     * @return BelongsTo<DocumentoConvocatoria, $this>
     */
    public function escaneo(): BelongsTo
    {
        return $this->belongsTo(DocumentoConvocatoria::class, 'escaneo_documento_id');
    }

    /**
     * @return HasOne<Publicacion, $this>
     */
    public function publicacion(): HasOne
    {
        return $this->hasOne(Publicacion::class);
    }
}
