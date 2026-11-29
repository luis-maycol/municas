<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Enums\TipoEtapaEvaluacion;
use Database\Factories\EtapaEvaluacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Etapa evaluable de una convocatoria (FR-011): peso en porcentaje y puntajes máximo y mínimo
 * aprobatorio, con dos decimales (se leen como texto para no perder precisión).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property TipoEtapaEvaluacion $tipo
 * @property int $peso_porcentaje
 * @property string $puntaje_maximo
 * @property string $puntaje_minimo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 */
#[Table('etapas_evaluacion')]
#[Fillable(['tipo', 'peso_porcentaje', 'puntaje_maximo', 'puntaje_minimo'])]
class EtapaEvaluacion extends Model
{
    /** @use HasFactory<EtapaEvaluacionFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoEtapaEvaluacion::class,
            'peso_porcentaje' => 'integer',
            'puntaje_maximo' => 'decimal:2',
            'puntaje_minimo' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Convocatoria, $this>
     */
    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }
}
