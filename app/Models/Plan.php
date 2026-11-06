<?php

namespace App\Models;

use App\Enums\PeriodoContratado;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Plan comercial de la plataforma. Es global: no pertenece a ningún tenant.
 *
 * @property int $id
 * @property string $nombre
 * @property string $descripcion
 * @property int $max_convocatorias_activas
 * @property int $max_usuarios
 * @property int $max_almacenamiento_mb
 * @property int $precio_mensual_centimos
 * @property int $precio_trimestral_centimos
 * @property int $precio_anual_centimos
 * @property bool $visible
 * @property bool $recomendado
 * @property-read int|null $recomendado_unico
 * @property int $orden
 * @property int $version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('planes')]
#[Fillable([
    'nombre',
    'descripcion',
    'max_convocatorias_activas',
    'max_usuarios',
    'max_almacenamiento_mb',
    'precio_mensual_centimos',
    'precio_trimestral_centimos',
    'precio_anual_centimos',
    'visible',
    'recomendado',
    'orden',
])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    /**
     * Los límites y precios llegan del formulario como texto: así se guardan y se auditan como enteros.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_convocatorias_activas' => 'integer',
            'max_usuarios' => 'integer',
            'max_almacenamiento_mb' => 'integer',
            'precio_mensual_centimos' => 'integer',
            'precio_trimestral_centimos' => 'integer',
            'precio_anual_centimos' => 'integer',
            'visible' => 'boolean',
            'recomendado' => 'boolean',
            'orden' => 'integer',
            'version' => 'integer',
        ];
    }

    /**
     * Precio vigente del plan para el periodo, en céntimos con IGV incluido (R-21).
     */
    public function precio(PeriodoContratado $periodo): int
    {
        return match ($periodo) {
            PeriodoContratado::Mensual => $this->precio_mensual_centimos,
            PeriodoContratado::Trimestral => $this->precio_trimestral_centimos,
            PeriodoContratado::Anual => $this->precio_anual_centimos,
        };
    }

    /**
     * @return HasMany<Municipalidad, $this>
     */
    public function municipalidades(): HasMany
    {
        return $this->hasMany(Municipalidad::class);
    }
}
