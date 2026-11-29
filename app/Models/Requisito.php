<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Enums\GrupoRequisito;
use Database\Factories\RequisitoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Requisito del perfil de un puesto (FR-003). Su `id` es estable al editar: la evaluación
 * curricular lo marcará como «cumple» o «no cumple» por ítem.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $puesto_id
 * @property GrupoRequisito $grupo
 * @property string $descripcion
 * @property int $orden
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Puesto $puesto
 */
#[Table('requisitos')]
#[Fillable(['grupo', 'descripcion', 'orden'])]
class Requisito extends Model
{
    /** @use HasFactory<RequisitoFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grupo' => GrupoRequisito::class,
            'orden' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Puesto, $this>
     */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }
}
