<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Database\Factories\MarcaRequisitoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Marca «cumple» o «no cumple» de un requisito en una evaluación (FR-005). La observación es
 * obligatoria cuando no cumple. Nada es asignable en masa.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $evaluacion_id
 * @property int $requisito_id
 * @property bool $cumple
 * @property string|null $observacion
 * @property int $marcado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Evaluacion $evaluacion
 * @property-read Requisito $requisito
 * @property-read User $marcadoPor
 */
#[Table('marcas_requisito')]
#[Fillable([])]
class MarcaRequisito extends Model
{
    /** @use HasFactory<MarcaRequisitoFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cumple' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Evaluacion, $this>
     */
    public function evaluacion(): BelongsTo
    {
        return $this->belongsTo(Evaluacion::class);
    }

    /**
     * @return BelongsTo<Requisito, $this>
     */
    public function requisito(): BelongsTo
    {
        return $this->belongsTo(Requisito::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function marcadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marcado_por');
    }
}
