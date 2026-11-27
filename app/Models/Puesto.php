<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Database\Factories\PuestoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Puesto de una convocatoria (FR-002). Pertenece a la municipalidad de su convocatoria y se
 * autoriza a través de ella. La remuneración se guarda en céntimos y se muestra en soles.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property string $cargo
 * @property string $unidad_organica
 * @property int $plazas
 * @property int $remuneracion_centimos
 * @property string $lugar_prestacion
 * @property string $duracion_contrato
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 * @property-read Collection<int, Requisito> $requisitos
 */
#[Table('puestos')]
#[Fillable(['cargo', 'unidad_organica', 'plazas', 'remuneracion_centimos', 'lugar_prestacion', 'duracion_contrato', 'orden'])]
class Puesto extends Model
{
    /** @use HasFactory<PuestoFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plazas' => 'integer',
            'remuneracion_centimos' => 'integer',
            'orden' => 'integer',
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
     * @return HasMany<Requisito, $this>
     */
    public function requisitos(): HasMany
    {
        return $this->hasMany(Requisito::class)->orderBy('orden')->orderBy('id');
    }
}
