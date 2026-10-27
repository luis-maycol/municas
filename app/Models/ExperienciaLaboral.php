<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ExperienciaLaboralFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Experiencia del postulante, reutilizable en cualquier municipalidad. Global: sin tenant.
 * Con `actual` no tiene fecha de fin; sin ella, la fecha de fin es obligatoria (CHECK, FR-013).
 *
 * @property int $id
 * @property int $postulante_id
 * @property string $entidad
 * @property string $cargo
 * @property string|null $funciones
 * @property CarbonImmutable $fecha_inicio
 * @property CarbonImmutable|null $fecha_fin
 * @property bool $actual
 * @property bool $es_sector_publico
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Postulante $postulante
 */
#[Table('experiencias_laborales')]
#[Fillable(['entidad', 'cargo', 'funciones', 'fecha_inicio', 'fecha_fin', 'actual', 'es_sector_publico'])]
class ExperienciaLaboral extends Model
{
    /** @use HasFactory<ExperienciaLaboralFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'immutable_date',
            'fecha_fin' => 'immutable_date',
            'actual' => 'boolean',
            'es_sector_publico' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Postulante, $this>
     */
    public function postulante(): BelongsTo
    {
        return $this->belongsTo(Postulante::class);
    }
}
