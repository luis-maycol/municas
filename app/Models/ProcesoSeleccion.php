<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Database\Factories\ProcesoSeleccionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fila de exclusión mutua por convocatoria (R-100): toda escritura de la feature 006 la bloquea
 * con `lockForUpdate()` en lugar de bloquear la convocatoria (Regla 2). La crea
 * `GuardaDeEvaluacion::bloquear()` con `createOrFirst`.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $convocatoria_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Convocatoria $convocatoria
 */
#[Table('procesos_seleccion')]
#[Fillable([])]
class ProcesoSeleccion extends Model
{
    /** @use HasFactory<ProcesoSeleccionFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * @return BelongsTo<Convocatoria, $this>
     */
    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }
}
