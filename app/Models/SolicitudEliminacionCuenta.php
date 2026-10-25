<?php

namespace App\Models;

use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoSolicitud;
use Carbon\CarbonImmutable;
use Database\Factories\SolicitudEliminacionCuentaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud de eliminación de cuenta (derechos ARCO). Al aprobarse, la cuenta se anonimiza y
 * esta fila se conserva (FR-019, R-18). Global: sin tenant.
 *
 * @property int $id
 * @property int $postulante_id
 * @property string|null $motivo
 * @property EstadoSolicitud $estado
 * @property int|null $revisada_por
 * @property CarbonImmutable|null $revisada_en
 * @property string|null $observacion
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Postulante $postulante
 * @property-read User|null $revisor
 */
#[Table('solicitudes_eliminacion_cuenta')]
#[Fillable(['motivo', 'estado'])]
class SolicitudEliminacionCuenta extends Model
{
    /** @use HasFactory<SolicitudEliminacionCuentaFactory> */
    use GuardaMicrosegundos, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoSolicitud::class,
            'revisada_en' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Postulante, $this>
     */
    public function postulante(): BelongsTo
    {
        return $this->belongsTo(Postulante::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisada_por');
    }
}
