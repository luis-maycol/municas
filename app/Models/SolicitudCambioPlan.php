<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use App\Concerns\GuardaMicrosegundos;
use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\PeriodoContratado;
use Carbon\CarbonImmutable;
use Database\Factories\SolicitudCambioPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud de cambio de plan de una municipalidad (FR-023 a FR-032, R-25). Pertenece al
 * tenant: un acceso desde otra municipalidad responde 404. Guarda una copia del plan, periodo
 * y precio al enviarse y el precio aplicado al aprobarse. Las transiciones (retirar, aprobar,
 * rechazar) usan sentencias condicionales `WHERE estado = 'pendiente'`; solo `comentario` es
 * asignable en masa.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $solicitada_por
 * @property int $plan_actual_id
 * @property PeriodoContratado $periodo_actual
 * @property int $precio_actual_centimos
 * @property int $plan_solicitado_id
 * @property PeriodoContratado $periodo_solicitado
 * @property string $comentario
 * @property EstadoSolicitudCambioPlan $estado
 * @property-read int|null $pendiente_por_tenant
 * @property CarbonImmutable $enviada_en
 * @property int|null $resuelta_por
 * @property CarbonImmutable|null $resuelta_en
 * @property string|null $observacion
 * @property int|null $precio_aplicado_centimos
 * @property int|null $retirada_por
 * @property CarbonImmutable|null $retirada_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Municipalidad $municipalidad
 * @property-read Plan $planActual
 * @property-read Plan $planSolicitado
 */
#[Table('solicitudes_cambio_plan')]
#[Fillable(['comentario'])]
class SolicitudCambioPlan extends Model
{
    /** @use HasFactory<SolicitudCambioPlanFactory> */
    use BelongsToTenant, GuardaMicrosegundos, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'periodo_actual' => PeriodoContratado::class,
            'precio_actual_centimos' => 'integer',
            'periodo_solicitado' => PeriodoContratado::class,
            'estado' => EstadoSolicitudCambioPlan::class,
            'enviada_en' => 'immutable_datetime',
            'resuelta_en' => 'immutable_datetime',
            'precio_aplicado_centimos' => 'integer',
            'retirada_en' => 'immutable_datetime',
        ];
    }

    public function estaPendiente(): bool
    {
        return $this->estado === EstadoSolicitudCambioPlan::Pendiente;
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function planActual(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_actual_id');
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function planSolicitado(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_solicitado_id');
    }
}
